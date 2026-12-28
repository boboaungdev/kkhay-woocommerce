=== Kkhay ===
Contributors: boboaungdev, kkhay
Donate link: https://kkhay.com
Tags: crypto, payment gateway, woocommerce, usdt, usdc
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.5
License: MIT
License URI: https://opensource.org/licenses/MIT

Accept non-custodial and custodial crypto payments (USDT, USDC, BNB, ETH on BSC, Polygon, Arbitrum, Base, Ethereum) in your store.

== Description ==

**K Khay** is the official payment gateway for **[K Khay](https://kkhay.com)**.

Accept payments directly to your wallet in stablecoins and popular cryptocurrencies with **zero chargebacks**, **instant on-chain verification**, and **frictionless checkout**.

### 🌟 Key Features

* **Multi-Chain Support (Default Base / USDC)**: Accept ERC-20/BEP-20 tokens (USDT, USDC, etc.) and native coins across 185+ EVM networks (default: Base / USDC). Non-EVM networks (TRON, Solana, TON, Bitcoin, Dogecoin, Litecoin, XRP, Bitcoin Cash) accept native coins only (TRX, SOL, TON, BTC, DOGE, LTC, XRP, BCH).
* **Native Tokens**: Accept BNB and ETH directly.
* **Non-Custodial & Sovereign**: Receive payments directly into your own wallets — no third-party freezes or chargebacks.
* **Hosted Checkout Experience**: Seamless, mobile-responsive checkout UI with dynamic QR codes, real-time blockchain monitoring, and multi-network selectors.
* **Instant Payment Notifications (IPN)**: Cryptographically secured webhooks (HMAC-SHA256) update WooCommerce order statuses instantly upon on-chain settlement.
* **High-Performance Order Storage (HPOS)**: 100% compatible with modern WooCommerce HPOS database tables and Gutenberg Checkout Blocks.
* **Partial Payment Detection**: Flags underpaid orders to alert store administrators before fulfillment.
* **Self-Hosted Gateway Friendly**: Fully configurable base URL allows connecting to your private self-hosted K Khay gateway instance or the cloud gateway.

== External Services ==

This plugin relies on an external service — the **K Khay Payment Gateway API** (`https://api.kkhay.com` or your configured self-hosted gateway instance) — to create cryptocurrency payment invoices, track real-time blockchain settlement, and verify payment webhook signatures.

* **What the service is**: K Khay Sovereign Crypto Gateway provides non-custodial cryptocurrency checkout processing (USDT, USDC, BNB, ETH on BSC, Polygon, Arbitrum, Base, and Ethereum).
* **What data is sent**: When a customer selects K Khay at checkout and places an order, the plugin transmits order details including the order ID, payment amount, currency, return/cancel URLs, and your gateway API credentials to initiate the checkout session. Sensitive customer payment credentials (such as credit card numbers or private keys) are never requested, stored, or transmitted.
* **When data is sent**: Data is transmitted when a customer initiates payment at checkout, when invoice status is queried, and when receiving webhook payment callbacks.
* **Service Provider**: K Khay ([https://kkhay.com](https://kkhay.com))
* **Terms of Service**: [https://kkhay.com/terms](https://kkhay.com/terms)
* **Privacy Policy**: [https://kkhay.com/privacy](https://kkhay.com/privacy)

== Installation ==

1. Upload the `kkhay` folder to the `/wp-content/plugins/` directory, or upload `kkhay.zip` directly via **Plugins &rarr; Add New &rarr; Upload Plugin** in your WordPress admin.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Navigate to **WooCommerce &rarr; Settings &rarr; Payments**.
4. Click on **K Khay Crypto Gateway** to configure settings.
5. Enter your **Gateway API Key** and **Webhook / IPN Secret** (both required) from your [K Khay Dashboard](https://kkhay.com).
6. Copy the displayed IPN URL into your K Khay Dashboard under Webhook Settings.
7. Save changes and start accepting crypto payments!

== Frequently Asked Questions ==

= Does this plugin support WooCommerce Blocks checkout? =
Yes! K Khay fully supports both the classic WooCommerce checkout template and the new Gutenberg Cart & Checkout Blocks.

= Does this support High-Performance Order Storage (HPOS)? =
Yes. K Khay declares official compatibility with HPOS custom order tables.

= Are there any chargebacks with crypto? =
No. Blockchain payments are irreversible, completely eliminating fraudulent chargebacks.

= Where do I get my API Key? =
You can generate your gateway API keys and IPN webhook secret from your [K Khay Gateway Dashboard](https://kkhay.com).

== Changelog ==

= 1.0.5 =
* Security: Fail closed on webhooks when the Webhook / IPN Secret is empty (HTTP 503).
* Security: Require both Gateway API Key and Webhook / IPN Secret before enabling checkout (classic and Blocks), with an admin warning notice if misconfigured.
* Security: Verify payment method ownership, stored `_kkhay_invoice_id` binding, currency, and expected amount before calling `payment_complete()`.
* Security: Credit to miielp for responsibly disclosing the empty IPN secret webhook bypass.
* Sync: Added support for `payment.paid`, `payment.finished`, `payment.confirming`, `payment.failed`, and `invoice.canceled` events (plus legacy aliases) and snake_case webhook payload fields.
* Sync: Send top-level `customerName`, `customerEmail`, `amount`, and `currency` fields; surface HTTP 429 `Retry-After` guidance; document non-EVM native-only rule and `base`/`USDC` default.

= 1.0.4 =
* Multi-chain settlement expansion (USDT, USDC, BTC, ETH, SOL, TON, BNB, TRX, DOGE, XRP, LTC across 190+ chains).
* Updated API client to standard `/v1/gateway/invoices` endpoints with dual response unwrapping.
* Support for explicit `ipnCallbackUrl` invoice payload binding.
* Enhanced Gateway naming convention and documentation.

= 1.0.0 =
* Initial release of the official K Khay Crypto Payment Gateway for WooCommerce.
* Support for USDT, USDC, BNB, ETH on BSC, Polygon, Arbitrum, Base, and Ethereum.
* Full compatibility with WooCommerce HPOS and Blocks Checkout.
* HMAC-SHA256 cryptographic webhook verification.
