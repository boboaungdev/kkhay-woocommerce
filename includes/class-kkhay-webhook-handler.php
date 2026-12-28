<?php
/**
 * K Khay Webhook & IPN Handler for WooCommerce
 *
 * @package Kkhay_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Kkhay_Webhook_Handler
{
    /**
     * Gateway instance.
     *
     * @var object
     */
    private $gateway;

    public function __construct($gateway)
    {
        $this->gateway = $gateway;
    }

    /**
     * Handle incoming webhook requests.
     */
    public function handle(): void
    {
        $raw_body  = file_get_contents('php://input');
        $signature = '';

        if (isset($_SERVER['HTTP_X_KKHAY_SIGNATURE'])) {
            $signature = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_KKHAY_SIGNATURE']));
        } elseif (isset($_SERVER['HTTP_X_SIGNATURE'])) {
            $signature = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_SIGNATURE']));
        }

        if (empty($raw_body)) {
            $this->respond(400, 'Empty payload');
        }

        // Fail closed: never skip signature verification when IPN secret is missing.
        $secret = trim((string) $this->gateway->get_ipn_secret());
        if ('' === $secret) {
            $this->gateway->log('Webhook rejected: IPN secret is not configured.', 'error');
            $this->respond(503, 'Webhook secret is not configured');
        }

        $provided_signature = trim($signature);
        if ('' === $provided_signature) {
            $this->gateway->log('Webhook rejected: Missing signature header.', 'warning');
            $this->respond(401, 'Missing signature header');
        }

        $computed = strtolower(hash_hmac('sha256', $raw_body, $secret));
        if (!hash_equals($computed, strtolower($provided_signature))) {
            $this->gateway->log('Webhook rejected: Invalid signature.', 'warning');
            $this->respond(403, 'Invalid signature');
        }

        $event = json_decode($raw_body, true);
        if (!is_array($event)) {
            $this->respond(400, 'Invalid JSON');
        }

        $this->gateway->log('Webhook received event: ' . sanitize_text_field((string) ($event['event'] ?? 'unknown')));

        $this->process_event($event);

        $this->respond(200, 'Event processed');
    }

    /**
     * Process validated webhook event.
     *
     * @param array $event
     */
    private function process_event(array $event): void
    {
        $event_type = (string) ($event['event'] ?? '');
        $data       = isset($event['data']) && is_array($event['data']) ? $event['data'] : $event;

        $invoice_id = trim((string) ($data['invoice_id'] ?? $data['invoiceId'] ?? $data['id'] ?? ''));
        $order_id   = $data['order_id'] ?? $data['orderId'] ?? null;

        // Locate order either by order ID or stored invoice ID
        $order = null;
        if (!empty($order_id)) {
            $order = wc_get_order($order_id);
        }

        if (!$order && '' !== $invoice_id) {
            // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            $orders = wc_get_orders([
                'limit'        => 1,
                'meta_key'     => '_kkhay_invoice_id',
                'meta_value'   => sanitize_text_field($invoice_id),
                'meta_compare' => '=',
            ]);
            // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            if (!empty($orders)) {
                $order = $orders[0];
            }
        }

        if (!$order) {
            $this->gateway->log(sprintf('Order not found for Invoice ID: %s / Order ID: %s', $invoice_id, (string) $order_id));
            return;
        }

        // Verify order belongs to this payment gateway.
        if ($order->get_payment_method() !== $this->gateway->id) {
            $this->gateway->log(sprintf('Webhook rejected: Order #%d uses payment method "%s", not "%s".', $order->get_id(), $order->get_payment_method(), $this->gateway->id), 'warning');
            return;
        }

        // Verify strict invoice-to-order binding.
        $stored_invoice_id = trim((string) $order->get_meta('_kkhay_invoice_id'));
        if ('' === $stored_invoice_id || '' === $invoice_id || !hash_equals($stored_invoice_id, $invoice_id)) {
            $this->gateway->log(sprintf('Webhook rejected: Invoice ID mismatch for Order #%d (expected "%s", received "%s").', $order->get_id(), $stored_invoice_id, $invoice_id), 'warning');
            return;
        }

        switch ($event_type) {
            case 'payment.paid':
            case 'payment.finished':
            case 'invoice.paid':
            case 'invoice.completed':
                $this->handle_paid($order, $data);
                break;

            case 'payment.confirming':
                $this->handle_confirming($order, $data);
                break;

            case 'payment.failed':
            case 'invoice.expired':
                $this->handle_expired($order, $data);
                break;

            case 'invoice.canceled':
            case 'invoice.cancelled':
                $this->handle_cancelled($order, $data);
                break;

            case 'invoice.partial':
                $this->handle_partial($order, $data);
                break;

            default:
                $this->gateway->log('Unhandled event type: ' . $event_type);
                break;
        }
    }

    private function handle_paid(WC_Order $order, array $data): void
    {
        if ($order->is_paid()) {
            $this->gateway->log(sprintf('Order #%d is already marked paid.', $order->get_id()));
            return;
        }

        // Verify terminal paid status if present in payload.
        if (isset($data['status']) && '' !== trim((string) $data['status'])) {
            $status = strtoupper(trim((string) $data['status']));
            if (!in_array($status, ['PAID', 'COMPLETED', 'FINISHED'], true)) {
                $this->gateway->log(sprintf('Webhook rejected: Unexpected status "%s" for paid event on Order #%d.', $status, $order->get_id()), 'warning');
                return;
            }
        }

        // Verify invoice currency matches order currency.
        $webhook_currency  = strtoupper(trim((string) ($data['price_currency'] ?? $data['priceCurrency'] ?? $data['currency'] ?? '')));
        $expected_currency = strtoupper(trim((string) ($order->get_meta('_kkhay_expected_currency') ?: $order->get_currency())));
        if ('' === $webhook_currency || $webhook_currency !== $expected_currency) {
            $this->gateway->log(sprintf('Webhook rejected: Currency mismatch for Order #%d (expected %s, received %s).', $order->get_id(), $expected_currency, $webhook_currency ?: 'empty'), 'error');
            /* translators: 1: Expected currency, 2: Received currency */
            $order->add_order_note(sprintf(esc_html__('K Khay Alert: Payment currency mismatch detected (expected %1$s, received %2$s). Order was not marked paid.', 'kkhay'), esc_html($expected_currency), esc_html($webhook_currency ?: 'unknown')));
            return;
        }

        // Verify invoice price amount covers order total (allow 0.01 rounding tolerance).
        $raw_amount      = $data['price_amount'] ?? $data['priceAmount'] ?? $data['amount'] ?? null;
        $expected_amount = (float) ($order->get_meta('_kkhay_expected_amount') ?: $order->get_total());
        if (!is_numeric($raw_amount) || ((float) $raw_amount + 0.01) < $expected_amount) {
            $received_display = is_numeric($raw_amount) ? (string) $raw_amount : 'missing';
            $this->gateway->log(sprintf('Webhook rejected: Amount mismatch for Order #%d (expected %.2f, received %s).', $order->get_id(), $expected_amount, $received_display), 'error');
            /* translators: 1: Expected amount, 2: Received amount, 3: Currency */
            $order->add_order_note(sprintf(esc_html__('K Khay Alert: Payment amount mismatch detected (expected %1$s %3$s, received %2$s). Order was not marked paid.', 'kkhay'), esc_html(number_format($expected_amount, 2, '.', '')), esc_html($received_display), esc_html($expected_currency)));
            return;
        }

        $tx_hash   = sanitize_text_field((string) ($data['tx_hash'] ?? $data['txHash'] ?? ''));
        $pay_token = sanitize_text_field((string) ($data['pay_token'] ?? $data['payToken'] ?? ''));
        $network   = sanitize_text_field((string) ($data['pay_network'] ?? $data['payNetwork'] ?? ''));
        $amount    = sanitize_text_field((string) ($data['pay_amount'] ?? $data['payAmount'] ?? ''));

        /* translators: 1: Token symbol, 2: Blockchain network, 3: Amount, 4: Token symbol */
        $note = sprintf(esc_html__('K Khay: Payment confirmed via %1$s on %2$s. Amount: %3$s %4$s.', 'kkhay'), esc_html(strtoupper($pay_token)), esc_html(strtoupper($network)), esc_html($amount), esc_html(strtoupper($pay_token)));

        if ('' !== $tx_hash) {
            /* translators: %s: Blockchain transaction hash */
            $note .= ' ' . sprintf(esc_html__('Tx Hash: %s', 'kkhay'), esc_html($tx_hash));
            $order->update_meta_data('_kkhay_tx_hash', $tx_hash);
        }

        $order->add_order_note($note);

        $target_status = $this->gateway->get_completed_order_status();
        if ('completed' === $target_status) {
            $order->payment_complete($tx_hash);
            $order->update_status('completed', esc_html__('Order auto-completed after crypto settlement.', 'kkhay'));
        } else {
            $order->payment_complete($tx_hash);
        }

        $this->gateway->log(sprintf('Order #%d marked paid successfully.', $order->get_id()));
    }

    private function handle_confirming(WC_Order $order, array $data): void
    {
        if ($order->is_paid()) {
            return;
        }

        $tx_hash = sanitize_text_field((string) ($data['tx_hash'] ?? $data['txHash'] ?? ''));
        if ('' !== $tx_hash) {
            /* translators: %s: Blockchain transaction hash */
            $order->add_order_note(sprintf(esc_html__('K Khay: Payment detected on-chain and awaiting confirmations. Tx Hash: %s', 'kkhay'), esc_html($tx_hash)));
        } else {
            $order->add_order_note(esc_html__('K Khay: Payment detected on-chain and awaiting confirmations.', 'kkhay'));
        }
        $this->gateway->log(sprintf('Order #%d payment confirming.', $order->get_id()));
    }

    private function handle_expired(WC_Order $order, array $data): void
    {
        if ($order->has_status(['pending', 'on-hold'])) {
            $order->update_status('cancelled', esc_html__('K Khay: Crypto invoice expired or payment failed.', 'kkhay'));
            $this->gateway->log(sprintf('Order #%d marked cancelled (invoice expired/failed).', $order->get_id()));
        }
    }

    private function handle_cancelled(WC_Order $order, array $data): void
    {
        if ($order->has_status(['pending', 'on-hold'])) {
            $order->update_status('cancelled', esc_html__('K Khay: Invoice was cancelled.', 'kkhay'));
            $this->gateway->log(sprintf('Order #%d marked cancelled.', $order->get_id()));
        }
    }

    private function handle_partial(WC_Order $order, array $data): void
    {
        $paid  = sanitize_text_field((string) ($data['pay_amount'] ?? $data['payAmount'] ?? $data['paidAmount'] ?? '0'));
        $token = sanitize_text_field((string) ($data['pay_token'] ?? $data['payToken'] ?? ''));
        /* translators: 1: Paid amount, 2: Token symbol */
        $order->add_order_note(sprintf(esc_html__('K Khay Alert: Underpayment detected. Customer paid %1$s %2$s. Please check with customer before fulfilling.', 'kkhay'), esc_html($paid), esc_html(strtoupper($token))));
        $this->gateway->log(sprintf('Order #%d underpaid warning recorded.', $order->get_id()));
    }

    private function respond(int $code, string $message): void
    {
        status_header($code);
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode(['status' => $code < 400 ? 'success' : 'error', 'message' => $message]);
        exit;
    }
}

// Backward compatibility alias
if (!class_exists('WC_Kkhay_Webhook_Handler')) {
    class_alias('Kkhay_Webhook_Handler', 'WC_Kkhay_Webhook_Handler');
}
