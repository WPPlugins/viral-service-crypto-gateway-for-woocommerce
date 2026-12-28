<?php
if (!defined('ABSPATH')) exit;
class AVCG_Crypto_Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
 protected $name = 'av_crypto';
 private $gateway;
 public function initialize() {
  $this->settings = get_option('woocommerce_av_crypto_settings', array());
  $gateways = WC()->payment_gateways()->payment_gateways();
  $this->gateway = $gateways[$this->name] ?? null;
 }
 public function is_active() { return $this->gateway && $this->gateway->enabled === 'yes' && count($this->gateway->available_coins()) > 0; }
 public function get_payment_method_script_handles() {
  wp_register_script('avcg-blocks', plugins_url('../assets/checkout.js', __FILE__), array('wc-blocks-registry','wc-settings','wp-element','wp-html-entities'), '1.1.0', true);
  return array('avcg-blocks');
 }
 public function get_payment_method_data() {
  return array('title'=>$this->get_setting('title','Cryptocurrency'), 'description'=>$this->get_setting('description',''), 'coins'=>$this->gateway ? $this->gateway->available_coins() : array(), 'supports'=>array('products'));
 }
}
