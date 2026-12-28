<?php
/**
 * Plugin Name: Viral Service Crypto Gateway for WooCommerce
 * Description: Direct Bitcoin payments to your own wallet, with automatic conversion and manual verification.
 * Version: 1.3.1
 * Author: Viral Service
 * Author URI: https://viralservice.com/
 * Text Domain: viral-service-crypto-gateway-for-woocommerce
 * Requires Plugins: woocommerce
 * License: GPL-3.0-or-later
 */
if (!defined('ABSPATH')) exit;
add_action('plugins_loaded', function () {
 if (!class_exists('WC_Payment_Gateway')) return;
 class AVCG_Crypto_Gateway extends WC_Payment_Gateway {
  private $coins = array('btc'=>array('Bitcoin (BTC)','bitcoin',8,'bitcoin'));
  public function __construct() {
   $this->id='av_crypto'; $this->method_title='Crypto Gateway'; $this->method_description='Direct Bitcoin wallet payments. No payment processor.'; $this->has_fields=true;
   $this->init_form_fields(); $this->init_settings(); $this->enabled=$this->get_option('enabled','no'); $this->title=$this->get_option('title'); $this->description=$this->get_option('description');
   add_action('woocommerce_update_options_payment_gateways_'.$this->id,array($this,'process_admin_options'));
   add_action('woocommerce_before_thankyou',array($this,'thank_you_page'),5);
   add_action('woocommerce_thankyou_'.$this->id,array($this,'thank_you_page'),5);
  }
  public function admin_options() {
   parent::admin_options();
   echo '<div style="border:1px solid #2271b1;padding:20px;margin:20px 0;background:#fff"><h2>Upgrade to Multi-Crypto – €19</h2><p>Accept Ethereum, Litecoin, Dogecoin, Bitcoin Cash, Solana, TRON, BNB, Cardano, Monero, USDT and USDC on supported networks.</p><p><a class="button button-primary" href="'.esc_url('https://www.andreavittorini.com/product/woocommerce-crypto-gateway/'). '">Get the full version – €19</a></p></div>';
  }
  public function init_form_fields() {
   $this->form_fields=array('enabled'=>array('title'=>'Enable/Disable','type'=>'checkbox','label'=>'Enable Bitcoin payments','default'=>'no'), 'title'=>array('title'=>'Title','type'=>'text','default'=>'Bitcoin'), 'description'=>array('title'=>'Customer message','type'=>'textarea','default'=>'Payment instructions appear after placing your order.'), 'wallet_heading'=>array('title'=>'Wallet addresses','type'=>'title','description'=>'Enter a public receiving address to enable a currency. Leave blank to disable it. Use the exact network shown. Do not enter private keys or seed phrases. Use wallets that do not require a memo or destination tag.'));
   foreach($this->coins as $key=>$coin) $this->form_fields['wallet_'.$key]=array('title'=>$coin[0],'type'=>'text','default'=>'');
  }
  private function wallets() { $out=array(); foreach($this->coins as $key=>$coin) { $address=trim((string)$this->get_option('wallet_'.$key,'')); if ($address!=='' && preg_match('/^(?:[13][a-km-zA-HJ-NP-Z1-9]{25,34}|bc1[ac-hj-np-z02-9]{11,87})$/D',$address)) $out[$key]=$address; } return $out; }
  public function available_coins() { $out=array(); foreach($this->wallets() as $key=>$address) $out[]=array('value'=>$key,'label'=>$this->coins[$key][0]); return $out; }
  public function is_available() { return parent::is_available() && count($this->wallets())>0; }
  public function payment_fields() {
   if($this->description) echo wp_kses_post(wpautop(esc_html($this->description)));

  }
  private function selection() { return 'btc'; }
  public function validate_fields() { $wallets=$this->wallets(); if(!isset($wallets[$this->selection()])) { wc_add_notice('Please select an available cryptocurrency.','error'); return false; } return true; }
  private function rate($id,$currency) {
   $currency=strtolower($currency); if(!preg_match('/^[a-z]{3}$/D',$currency)) return false;
   $cache='avcg_'.md5($id.'_'.$currency); $rate=get_transient($cache); if(is_numeric($rate) && $rate>0) return (float)$rate;
   $url=add_query_arg(array('ids'=>$id,'vs_currencies'=>$currency),'https://api.coingecko.com/api/v3/simple/price');
   $response=wp_remote_get($url,array('timeout'=>10,'redirection'=>0));
   if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200) return false;
   $data=json_decode(wp_remote_retrieve_body($response),true); $rate=$data[$id][$currency]??null;
   if(!is_numeric($rate)||!is_finite((float)$rate)||$rate<=0) return false;
   set_transient($cache,(float)$rate,60); return (float)$rate;
  }
  public function process_payment($order_id) {
   $order=wc_get_order($order_id); $key=$this->selection(); $wallets=$this->wallets();
   if(!$order||!isset($wallets[$key])) { wc_add_notice('Please select an available cryptocurrency.','error'); return array('result'=>'failure'); }
   if($order->is_paid() || $order->has_status('on-hold')) { wc_add_notice('This order already has payment instructions.','error'); return array('result'=>'failure'); }
   $coin=$this->coins[$key]; $rate=$this->rate($coin[1],$order->get_currency());
   if(!$rate) { wc_add_notice('Cryptocurrency exchange rate temporarily unavailable for this currency. Please try again or choose another payment method.','error'); return array('result'=>'failure'); }
   $amount=number_format((float)$order->get_total()/$rate,$coin[2],'.','');
   if((float)$amount<=0) { wc_add_notice('Order amount is too small for this cryptocurrency.','error'); return array('result'=>'failure'); }
   $order->update_meta_data('_avcg_coin',$key); $order->update_meta_data('_avcg_label',$coin[0]); $order->update_meta_data('_avcg_address',$wallets[$key]); $order->update_meta_data('_avcg_amount',$amount); $order->update_meta_data('_avcg_rate',(string)$rate); $order->update_meta_data('_avcg_time',time()); $order->update_meta_data('_avcg_scheme',$coin[3]); $order->save();
   $order->update_status('on-hold','Awaiting cryptocurrency payment.'); wc_reduce_stock_levels($order_id); if(WC()->cart) WC()->cart->empty_cart();
   return array('result'=>'success','redirect'=>$this->get_return_url($order));
  }
  public function thank_you_page($order_id) {
   static $rendered=array();
   $order=wc_get_order($order_id); if(!avcg_awaiting_payment($order)||isset($rendered[$order_id])) return;
   $key=avcg_request_order_key();
   if(!$key || !hash_equals($order->get_order_key(),$key)) return;
   if($order->get_user_id() && (int)$order->get_user_id()!==get_current_user_id() && !current_user_can('manage_woocommerce')) return;
   $address=$order->get_meta('_avcg_address'); $amount=$order->get_meta('_avcg_amount'); $label=$order->get_meta('_avcg_label'); $scheme=$order->get_meta('_avcg_scheme'); if(!$address||!$amount) return;
   $uri=$scheme ? $scheme.':'.$address.'?amount='.$amount : $address;
   $rendered[$order_id]=true;
   ?>
   <h1 class="avcg-payment-heading"><?php esc_html_e('Complete your payment','viral-service-crypto-gateway-for-woocommerce'); ?></h1>
   <div class="avcg-payment-panel" style="background-color:white;border:1px solid #ccc;padding:20px;display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;margin-bottom:40px">
    <div class="avcg-payment-data" style="flex:1 1 55%;min-width:0;overflow-wrap:anywhere">
     <p><strong>Order ID:</strong> <?php echo esc_html($order->get_id()); ?></p>
     <p><strong>Amount (<?php echo esc_html($order->get_currency()); ?>):</strong> <?php echo esc_html($order->get_total()); ?></p>
     <p><strong>Amount (<?php echo esc_html($label); ?>):</strong> <?php echo esc_html($amount); ?></p>
     <p><strong>Timestamp:</strong> <?php echo esc_html(wp_date('Y-m-d H:i:s T',(int)$order->get_meta('_avcg_time'))); ?></p>
     <p><strong>Wallet Address:</strong><br><?php echo esc_html($address); ?></p>
    </div><div class="avcg-payment-qr" style="flex:1 1 35%;min-width:0;text-align:center;margin-top:15px">
     <div id="avcg-qrcode" style="display:inline-block" data-payment="<?php echo esc_attr($uri); ?>"></div>
     <p style="font-size:14px;color:#555;margin-top:10px">Scan the QR code to pay with <?php echo esc_html($label); ?><?php if(!$scheme) echo '. Enter the exact amount shown above manually.'; ?></p>
    </div></div>
   <p class="avcg-payment-notice"><?php esc_html_e('Payment is awaiting manual verification. Your purchase will be confirmed after payment has been verified.','viral-service-crypto-gateway-for-woocommerce'); ?></p>
   <?php
   wp_enqueue_script('avcg-qr',plugins_url('assets/qr.js',__FILE__),array(),'1.0.0',true);
   wp_add_inline_script('avcg-qr','(function(){var e=document.getElementById("avcg-qrcode");if(e&&typeof QRCode!=="undefined")new QRCode(e,{text:e.dataset.payment,width:250,height:250});})();');
  }
 }
 add_filter('woocommerce_payment_gateways',function($methods){$methods[]='AVCG_Crypto_Gateway';return $methods;});
},11);
add_action('before_woocommerce_init',function(){if(class_exists('\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables',__FILE__,true);});

add_action('woocommerce_blocks_loaded', function () {
 if (!class_exists('\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) return;
 require_once __DIR__.'/includes/class-avcg-blocks.php';
 add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
  $registry->register(new AVCG_Crypto_Blocks());
 });
});
add_action('before_woocommerce_init', function () {
 if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
});

// Classic WooCommerce confirmation URLs carry the order key, not a WordPress nonce.
// This read-only helper never writes data; callers verify the key against the order.
function avcg_request_order_key() {
 // phpcs:disable WordPress.Security.NonceVerification.Recommended -- WooCommerce uses its per-order key on the read-only confirmation URL.
 if ( ! isset( $_GET['key'] ) || ! is_string( $_GET['key'] ) ) {
  return '';
 }
 return sanitize_text_field( wp_unslash( $_GET['key'] ) );
 // phpcs:enable WordPress.Security.NonceVerification.Recommended
}

// Only alter confirmation messaging for this gateway and its actual payment state.
function avcg_awaiting_payment($order) {
 return $order instanceof WC_Order && $order->get_payment_method()==='av_crypto' && !$order->is_paid() && $order->has_status('on-hold') && $order->get_meta('_avcg_address') && $order->get_meta('_avcg_amount');
}
function avcg_payment_confirmed($order) {
 return $order instanceof WC_Order && $order->get_payment_method()==='av_crypto' && $order->is_paid();
}
add_filter('woocommerce_thankyou_order_received_title',function($title,$order){
 if(avcg_awaiting_payment($order)) return '';
 if(avcg_payment_confirmed($order)) return __('Payment confirmed','viral-service-crypto-gateway-for-woocommerce');
 return $title;
},20,2);
add_filter('woocommerce_thankyou_order_received_text',function($text,$order){
 if(avcg_awaiting_payment($order)) return '';
 if(avcg_payment_confirmed($order)) return __('Thank you. Your payment has been confirmed.','viral-service-crypto-gateway-for-woocommerce');
 return $text;
},20,2);
// Classic checkout endpoint title; do not change unrelated orders or invalid keys.
add_filter('woocommerce_endpoint_order-received_title',function($title){
 if(!function_exists('is_order_received_page') || !is_order_received_page()) return $title;
 $order=wc_get_order(absint(get_query_var('order-received')));
 $key=avcg_request_order_key();
 if(!$order || !$key || !hash_equals($order->get_order_key(),$key)) return $title;
 if(avcg_awaiting_payment($order)) return __('Payment','viral-service-crypto-gateway-for-woocommerce');
 if(avcg_payment_confirmed($order)) return __('Payment confirmed','viral-service-crypto-gateway-for-woocommerce');
 return $title;
});
// Remove empty native status elements without moving DOM nodes or overriding templates.
add_filter('render_block_woocommerce/order-confirmation-status',function($html){
 if(strpos($html,'class="avcg-payment-panel"')===false) return $html;
 return preg_replace('~<(h1|p)>\s*</\1>~i','',$html);
},20);

// Scope confirmation layout styles to authorized orders using this gateway.
add_action('wp_enqueue_scripts', function () {
 if (!function_exists('is_order_received_page') || !is_order_received_page()) return;
 $order=wc_get_order(absint(get_query_var('order-received')));
 $key=avcg_request_order_key();
 if (!$order || !$key || !hash_equals($order->get_order_key(),$key) || $order->get_payment_method()!=='av_crypto') return;
 if ($order->get_user_id() && (int)$order->get_user_id()!==get_current_user_id() && !current_user_can('manage_woocommerce')) return;
 wp_enqueue_style('avcg-confirmation',plugins_url('assets/confirmation.css',__FILE__),array(),'1.3.0');
 add_filter('body_class',function($classes){$classes[]='avcg-confirmation';return $classes;});
},20);
