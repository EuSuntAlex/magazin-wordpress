<?php
/** Banner de cookies + Google Consent Mode v2 + Google Tag Manager. Nimic nu porneste inainte de acord. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Cookies, consimțământ și Tag Manager', 'grup' => 'legal',
	'descriere' => 'Banner cu „Accept” și „Refuz” la fel de vizibile, alegere pe categorii, Consent Mode v2. Încarcă GTM doar după acord.',
	'setari' => array(
		'gtm'      => array( 'eticheta' => 'Cod Google Tag Manager', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'De forma GTM-XXXXXXX. GA4 și Google Ads se adaugă în GTM. Meta și TikTok, fie acolo, fie prin pluginurile lor, nu în ambele.' ),
		'text'     => array( 'public' => 1, 'eticheta' => 'Textul bannerului', 'tip' => 'zona', 'implicit' => 'Folosim cookies necesare pentru coș și comandă. Cu acordul tău, folosim și cookies de statistică și de marketing.' ),
		'valabil'  => array( 'eticheta' => 'Reîntreabă după (zile)', 'tip' => 'numar', 'implicit' => 180 ),
		'versiune' => array( 'eticheta' => 'Versiunea politicii', 'tip' => 'numar', 'implicit' => 1, 'ajutor' => 'Mărește numărul ca să ceri din nou acordul tuturor.' ),
	),
	'porneste' => function () {
		add_action( 'wp_head', function () {
			$gtm = preg_match( '/^GTM-[A-Z0-9]+$/', (string) mro_set( 'cookies', 'gtm' ) ) ? mro_set( 'cookies', 'gtm' ) : '';
			?>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}
gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'granted',security_storage:'granted'});
window.mroAcord=function(a){gtag('consent','update',{analytics_storage:a.statistica?'granted':'denied',ad_storage:a.marketing?'granted':'denied',ad_user_data:a.marketing?'granted':'denied',ad_personalization:a.marketing?'granted':'denied'});dataLayer.push({event:'acord_cookies',acord_statistica:!!a.statistica,acord_marketing:!!a.marketing});
if((a.statistica||a.marketing)&&<?php echo wp_json_encode( $gtm ); ?>&&!window.mroGtm){window.mroGtm=1;dataLayer.push({'gtm.start':Date.now(),event:'gtm.js'});var s=document.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtm.js?id='+<?php echo wp_json_encode( $gtm ); ?>;document.head.append(s)}};
(function(){var m=document.cookie.match(/(?:^|; )mro_acord=([^;]+)/);if(m){try{var a=JSON.parse(decodeURIComponent(m[1]));if(a.v===<?php echo (int) mro_set( 'cookies', 'versiune' ); ?>){window.mroAles=a;mroAcord(a)}}catch(e){}}})();</script>
			<?php
		}, 1 );
		add_action( 'wp_footer', function () {
			echo mro_sablon( 'cookies', 'banner', array( 'text' => mro_set( 'cookies', 'text' ), 'zile' => (int) mro_set( 'cookies', 'valabil' ), 'versiune' => (int) mro_set( 'cookies', 'versiune' ), 'politica' => get_privacy_policy_url() ) ); // phpcs:ignore
		} );
		// WooCommerce tine minte din ce reclama sau site a venit clientul, cu cookie-urile sbjs_*, si le trece el insusi la marketing.
		add_filter( 'wc_order_attribution_allow_tracking', fn( $da ) => $da && mro_acord( 'marketing' ) );
		add_action( 'mro_zona_subsol', function () { echo '<button type="button" class="mro-link" data-mro-cookies>Setări cookies</button>'; }, 20 );
		add_shortcode( 'setari_cookies', fn() => '<button type="button" class="mro-buton mro-buton--contur" data-mro-cookies>Setări cookies</button>' );
	},
);
