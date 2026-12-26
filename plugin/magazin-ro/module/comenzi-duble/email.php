<?php
/** Emailul catre client: doua comenzi, un singur colet, cat are de platit. Se opreste sau i se rescrie subiectul din WooCommerce > Setari > Emailuri. */
defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'MRO_Email_Unite' ) && class_exists( 'WC_Email' ) ) {
	class MRO_Email_Unite extends WC_Email {
		private ?WC_Order $alta = null; private string $fel = 'unite';
		public function __construct() {
			$this->id = 'customer_mro_unite'; $this->customer_email = true; $this->title = 'Două comenzi într-un singur colet'; $this->email_group = 'order-updates'; $this->placeholders = array( '{order_date}' => '', '{order_number}' => '', '{comenzi}' => '' );
			$this->description = 'Îi spune clientului că două comenzi ale lui pleacă împreună și cât are de plătit. Pleacă atunci când le unești din pagina comenzii.'; parent::__construct();
		}
		public function get_default_subject() { return 'Comenzile {comenzi} pleacă într-un singur colet'; }
		public function get_default_heading() { return 'Primești un singur colet'; }
		public function trigger( WC_Order $o, WC_Order $alta, string $fel ): void {
			$this->setup_locale(); $this->object = $o; $this->alta = $alta; $this->fel = $fel; $this->recipient = $o->get_billing_email(); $this->placeholders = array( '{order_date}' => wc_format_datetime( $o->get_date_created() ), '{order_number}' => $o->get_order_number(), '{comenzi}' => $this->numere() );
			if ( $this->is_enabled() && $this->get_recipient() ) { $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() ); } $this->restore_locale();
		}
		private function numere(): string { return $this->object->get_order_number() . ' și ' . $this->alta->get_order_number(); }
		private function texte(): array {
			$o = $this->object; $n = $o->get_order_number(); $t = mro_lei( (float) $o->get_total(), $o->get_currency() ); $cod = 'cod' === $o->get_payment_method() && (float) $o->get_total() > 0;
			if ( 'colet' === $this->fel ) { return array( 'Am pus comenzile ' . $this->numere() . ' în același colet, deci primești o singură livrare.', $cod ? "La livrare plătești doar comanda $n: $t. Comanda {$this->alta->get_order_number()} e plătită deja." : 'Amândouă sunt plătite, nu mai ai nimic de plată.' ); }
			return array( 'Am pus comenzile ' . $this->numere() . " la un loc, ca să primești un singur colet. De acum contează doar comanda $n: mai jos are toate produsele și totalul nou.", $cod ? "La livrare plătești $t." : ( $o->has_status( 'on-hold' ) ? "Ai de plătit $t, într-o singură plată. Dacă ai trimis deja banii pentru una dintre ele, scrie-ne." : '' ) );
		}
		public function get_content_html() {
			ob_start(); do_action( 'woocommerce_email_header', $this->get_heading(), $this ); foreach ( array_filter( $this->texte() ) as $t ) { echo '<p>' . esc_html( $t ) . '</p>'; }
			do_action( 'woocommerce_email_order_details', $this->object, false, false, $this ); do_action( 'woocommerce_email_order_meta', $this->object, false, false, $this ); do_action( 'woocommerce_email_customer_details', $this->object, false, false, $this );
			if ( $this->get_additional_content() ) { echo wp_kses_post( wpautop( wptexturize( $this->get_additional_content() ) ) ); } do_action( 'woocommerce_email_footer', $this ); return ob_get_clean();
		}
		public function get_content_plain() { ob_start(); echo esc_html( $this->get_heading() ) . "\n\n" . esc_html( implode( "\n\n", array_filter( $this->texte() ) ) ) . "\n\n"; do_action( 'woocommerce_email_order_details', $this->object, false, true, $this ); do_action( 'woocommerce_email_customer_details', $this->object, false, true, $this ); return ob_get_clean(); }
	}
}
