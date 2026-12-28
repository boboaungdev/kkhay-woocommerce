<?php
/**
 * Main K Khay Payment Gateway Class for WooCommerce
 *
 * @package Kkhay_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Kkhay_WC_Gateway extends WC_Payment_Gateway
{
    private Kkhay_API $api;
    private WC_Logger $logger;

    public function __construct()
    {
        $this->id                 = 'kkhay';
        $this->icon               = apply_filters('kkhay_gateway_icon', KKHAY_WOOCOMMERCE_PLUGIN_URL . 'assets/images/kkhay-badge.svg');
        $this->has_fields         = false;
        $this->method_title       = __('K Khay Crypto Gateway', 'kkhay');
        $this->method_description = __('Accept sovereign, non-custodial crypto payments (USDT, USDC, BNB, ETH on BSC, Polygon, Arbitrum, Base, Ethereum) directly to your self-hosted or custodial K Khay gateway.', 'kkhay');

        // Load settings
        $this->init_form_fields();
        $this->init_settings();

        // Assign user configuration properties
        $this->title               = $this->get_option('title', __('Crypto (USDT, USDC, BNB, ETH via K Khay)', 'kkhay'));
        $this->description         = $this->get_option('description', __('Pay securely with cryptocurrency across multiple blockchains. Fast, zero chargebacks, and instant confirmation.', 'kkhay'));
        $this->enabled             = $this->get_option('enabled', 'no');
        $this->api_key             = trim((string) $this->get_option('api_key', ''));
        $this->ipn_secret          = trim((string) $this->get_option('ipn_secret', ''));
        $this->base_url            = $this->get_option('base_url', 'https://api.kkhay.com');
        $this->order_status_paid   = $this->get_option('order_status_paid', 'processing');
        $this->debug               = 'yes' === $this->get_option('debug', 'no');

        // Instantiate API client
        $this->api = new Kkhay_API($this->api_key, $this->base_url, 30, $this->debug);

        // Actions
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_api_wc_gateway_kkhay', [$this, 'handle_webhook']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_notices', [$this, 'admin_configuration_notice']);
    }

    /**
     * Define admin settings form fields.
     */
    public function init_form_fields(): void
    {
        $webhook_url = WC()->api_request_url('wc_gateway_kkhay');

        $this->form_fields = [
            'enabled' => [
                'title'       => __('Enable/Disable', 'kkhay'),
                'type'        => 'checkbox',
                'label'       => __('Enable K Khay Crypto Payment Gateway', 'kkhay'),
                'default'     => 'no',
            ],
            'title' => [
                'title'       => __('Title', 'kkhay'),
                'type'        => 'text',
                'description' => __('Payment method title displayed to customers during checkout.', 'kkhay'),
                'default'     => __('Crypto (USDT, USDC, BNB, ETH via K Khay)', 'kkhay'),
                'desc_tip'    => true,
            ],
            'description' => [
                'title'       => __('Description', 'kkhay'),
                'type'        => 'textarea',
                'description' => __('Payment method description displayed to customers during checkout.', 'kkhay'),
                'default'     => __('Pay securely with cryptocurrency across multiple blockchains. Fast, zero chargebacks, and instant settlement.', 'kkhay'),
            ],
            'api_key' => [
                'title'       => __('Gateway API Key', 'kkhay'),
                'type'        => 'password',
                'description' => __('Your secret gateway API key (starts with kkhay_live_ or kkhay_test_). Retrieve from your K Khay dashboard.', 'kkhay'),
                'default'     => '',
                'desc_tip'    => true,
            ],
            'ipn_secret' => [
                'title'       => __('Webhook / IPN Secret', 'kkhay'),
                'type'        => 'password',
                'description' => __('Required to enable checkout and verify HMAC-SHA256 signatures of incoming payment notifications. Retrieve from your K Khay Gateway Dashboard.', 'kkhay'),
                'default'     => '',
                'desc_tip'    => true,
            ],
            'base_url' => [
                'title'       => __('Gateway API Base URL', 'kkhay'),
                'type'        => 'text',
                'description' => __('Default is https://api.kkhay.com. Override only if self-hosting your K Khay gateway instance.', 'kkhay'),
                'default'     => 'https://api.kkhay.com',
                'desc_tip'    => true,
            ],
            'order_status_paid' => [
                'title'       => __('Order Status on Payment', 'kkhay'),
                'type'        => 'select',
                'description' => __('Status assigned to the order once crypto payment is confirmed on-chain.', 'kkhay'),
                'default'     => 'processing',
                'options'     => [
                    'processing' => __('Processing (Recommended for physical goods)', 'kkhay'),
                    'completed'  => __('Completed (Ideal for digital / downloadable items)', 'kkhay'),
                ],
            ],
            'webhook_url_info' => [
                'title'       => __('Instant Payment Notification (IPN) URL', 'kkhay'),
                'type'        => 'title',
                'description' => sprintf(
                    /* translators: %s: Webhook callback URL */
                    __('Copy and paste this URL into your K Khay Gateway Dashboard under Webhook Settings:<br><code>%s</code>', 'kkhay'),
                    esc_url($webhook_url)
                ),
            ],
            'debug' => [
                'title'       => __('Debug Logging', 'kkhay'),
                'type'        => 'checkbox',
                'label'       => __('Log API requests and webhook events to WooCommerce Status Logs', 'kkhay'),
                'default'     => 'no',
                'description' => __('Logs can be viewed in WooCommerce &rarr; Status &rarr; Logs.', 'kkhay'),
            ],
        ];
    }

    /**
     * Enqueue CSS styling for checkout.
     */
    public function enqueue_assets(): void
    {
        if (is_checkout() || is_checkout_pay_page()) {
            wp_enqueue_style(
                'kkhay',
                KKHAY_WOOCOMMERCE_PLUGIN_URL . 'assets/css/kkhay.css',
                [],
                KKHAY_WOOCOMMERCE_VERSION
            );
        }
    }

    /**
     * Require both API key and IPN secret before exposing the gateway at checkout.
     */
    public function is_available(): bool
    {
        if (!parent::is_available()) {
            return false;
        }

        return '' !== trim($this->api_key) && '' !== trim($this->ipn_secret);
    }

    /**
     * Warn store administrators when the gateway is enabled without required credentials.
     */
    public function admin_configuration_notice(): void
    {
        if (!is_admin() || 'yes' !== $this->enabled) {
            return;
        }

        if ('' !== trim($this->api_key) && '' !== trim($this->ipn_secret)) {
            return;
        }

        $settings_url = admin_url('admin.php?page=wc-settings&tab=checkout&section=' . $this->id);
        echo '<div class="notice notice-warning"><p>';
        printf(
            /* translators: %s: WooCommerce K Khay settings URL */
            wp_kses(
                __('<strong>K Khay Crypto Gateway:</strong> Checkout and webhook processing are disabled until both your <strong>Gateway API Key</strong> and <strong>Webhook / IPN Secret</strong> are configured in <a href="%s">settings</a>.', 'kkhay'),
                [
                    'strong' => [],
                    'a'      => ['href' => []],
                ]
            ),
            esc_url($settings_url)
        );
        echo '</p></div>';
    }

    /**
     * Process order payment and redirect to K Khay Hosted Checkout.
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            wc_add_notice(esc_html__('Unable to find order. Please try again.', 'kkhay'), 'error');
            return ['result' => 'fail'];
        }

        if ('' === trim($this->api_key) || '' === trim($this->ipn_secret)) {
            $this->log('Payment rejected: Gateway API Key or Webhook / IPN Secret is not configured.', 'error');
            wc_add_notice(esc_html__('K Khay gateway is not fully configured. Please contact the store administrator.', 'kkhay'), 'error');
            return ['result' => 'fail'];
        }

        try {
            $amount   = (float) $order->get_total();
            $currency = strtoupper($order->get_currency());

            $webhook_url    = WC()->api_request_url('wc_gateway_kkhay');
            $return_url     = $this->get_return_url($order);
            $cancel_url     = $order->get_cancel_order_url();
            $customer_name  = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            $customer_email = $order->get_billing_email();

            /* translators: 1: Order number, 2: Site name */
            $order_title = sprintf(esc_html__('Order #%1$s on %2$s', 'kkhay'), esc_html($order->get_order_number()), esc_html(get_bloginfo('name')));
            /* translators: 1: Order number, 2: Item count */
            $order_desc  = sprintf(esc_html__('Payment for order #%1$s (%2$d item(s))', 'kkhay'), esc_html($order->get_order_number()), (int) $order->get_item_count());

            $payload = [
                'amount'         => $amount,
                'currency'       => $currency,
                'priceAmount'    => $amount,
                'priceCurrency'  => $currency,
                'orderId'        => (string) $order->get_id(),
                'title'          => $order_title,
                'description'    => $order_desc,
                'customerName'   => $customer_name,
                'customerEmail'  => $customer_email,
                'redirectUrl'    => $return_url,
                'cancelUrl'      => $cancel_url,
                'ipnCallbackUrl' => $webhook_url,
                'ipnUrl'         => $webhook_url,
                'metadata'       => [
                    'source'         => 'woocommerce',
                    'order_id'       => $order->get_id(),
                    'order_key'      => $order->get_order_key(),
                    'customer_email' => $customer_email,
                    'customer_name'  => $customer_name,
                ],
            ];

            $this->log(sprintf('Creating invoice for Order #%d: Total %s %s', $order->get_id(), $amount, $currency));

            $response = $this->api->create_invoice($payload);
            $invoice  = $response['invoice'] ?? $response['data'] ?? $response;

            $invoice_id = $invoice['id'] ?? $invoice['invoiceId'] ?? null;
            $hosted_url = $invoice['hostedUrl'] ?? $invoice['hosted_url'] ?? $invoice['checkoutUrl'] ?? null;

            if (empty($invoice_id) || empty($hosted_url)) {
                throw new Exception(esc_html__('Invalid invoice response received from K Khay gateway.', 'kkhay'));
            }

            // Store metadata on order for strict webhook binding verification
            $order->update_meta_data('_kkhay_invoice_id', sanitize_text_field((string) $invoice_id));
            $order->update_meta_data('_kkhay_hosted_url', esc_url_raw((string) $hosted_url));
            $order->update_meta_data('_kkhay_expected_amount', (string) $amount);
            $order->update_meta_data('_kkhay_expected_currency', $currency);
            $order->save();

            // Set order status to pending payment
            /* translators: %s: K Khay invoice ID */
            $order->update_status('pending', sprintf(esc_html__('Awaiting K Khay crypto payment. Invoice ID: %s', 'kkhay'), esc_html($invoice_id)));

            // Reduce cart stock
            wc_reduce_stock_levels($order->get_id());

            // Clear cart
            WC()->cart->empty_cart();

            $this->log(sprintf('Order #%d created invoice %s, redirecting to %s', $order->get_id(), $invoice_id, $hosted_url));

            return [
                'result'   => 'success',
                'redirect' => $hosted_url,
            ];
        } catch (Exception $e) {
            $this->log('Payment error: ' . $e->getMessage(), 'error');
            /* translators: %s: Payment failure error message */
            wc_add_notice(sprintf(esc_html__('Payment failed: %s', 'kkhay'), esc_html($e->getMessage())), 'error');
            return ['result' => 'fail'];
        }
    }

    /**
     * Handle incoming webhooks.
     */
    public function handle_webhook(): void
    {
        $handler = new Kkhay_Webhook_Handler($this);
        $handler->handle();
    }

    public function get_ipn_secret(): string
    {
        return trim($this->ipn_secret);
    }

    public function get_completed_order_status(): string
    {
        return $this->order_status_paid;
    }

    /**
     * Internal logging helper.
     */
    public function log(string $message, string $level = 'info'): void
    {
        if ($this->debug && function_exists('wc_get_logger')) {
            wc_get_logger()->log($level, $message, ['source' => 'kkhay']);
        }
    }
}

// Backward compatibility alias
if (!class_exists('WC_Gateway_Kkhay')) {
    class_alias('Kkhay_WC_Gateway', 'WC_Gateway_Kkhay');
}
