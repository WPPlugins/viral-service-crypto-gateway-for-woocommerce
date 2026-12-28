=== Viral Service Crypto Gateway for WooCommerce ===
Contributors: viralservice
Tags: bitcoin, cryptocurrency, payments, woocommerce
Tested up to: 7.2
Stable tag: 1.3.1
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Accept Bitcoin directly into your own wallet with automatic price conversion and manual payment verification.

== Description ==
Accept Bitcoin without a payment processor or gateway transaction fees. Network fees still apply. Supports classic and block checkout. Quotes are fixed in order metadata and orders remain on hold until the merchant verifies receipt. No automatic blockchain verification.

Need more cryptocurrencies? [Get the full multi-crypto version (€19)](https://www.andreavittorini.com/product/woocommerce-crypto-gateway/). The free Bitcoin edition is fully functional without a license or time limit.

== Installation ==
1. Install and activate WooCommerce and this plugin.
   Do not activate the free and premium editions together.
2. Go to WooCommerce > Settings > Payments > Crypto Gateway.
3. Enter your public Bitcoin receiving address and enable the gateway. Never enter private keys or seed phrases. Verify the address independently.
4. Test on a staging store before accepting payments.

== External services ==
The plugin requests Bitcoin exchange rates from CoinGecko (https://api.coingecko.com/api/v3/simple/price). It sends the Bitcoin identifier and the order currency, not customer details or wallet addresses. The service receives the server IP. Rates are cached for 60 seconds. Checkout fails if a quote is unavailable.
Terms: https://www.coingecko.com/en/terms
Privacy: https://www.coingecko.com/en/privacy
QR codes are generated locally using the bundled QR encoder (see assets/QR-LICENSE.txt).

== Changelog ==
= 1.3.1 =
* Bitcoin-only public edition derived from version 1.3.0.
* Local QR generation and configurable receiving address.
