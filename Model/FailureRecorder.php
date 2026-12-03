<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Model;

use Magento\Framework\App\State;
use Magento\Framework\HTTP\Header;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Mconnect\FailedPaymentLog\Model\ResourceModel\FailedPayment as FailedPaymentResource;
use Psr\Log\LoggerInterface;

/**
 * Writes one row per failed placeOrder() call. Every error is caught here,
 * so the caller can always rethrow the original exception unchanged.
 */
class FailureRecorder
{
    /** Keys some payment methods use for the last four digits. Never cc_number. */
    private const LAST4_KEYS = ['cc_last_4', 'cc_last4', 'ccLast4', 'last4', 'last_4', 'card_last4', 'card_last_4'];
    private const BIN_KEYS = ['cc_bin', 'bin', 'card_bin', 'iin'];
    private const TYPE_KEYS = ['cc_type', 'card_type', 'cc_brand', 'card_brand', 'brand', 'ccType'];

    /** @var Config */
    private $config;

    /** @var FailedPaymentResource */
    private $resource;

    /** @var CartRepositoryInterface */
    private $cartRepository;

    /** @var RemoteAddress */
    private $remoteAddress;

    /** @var Header */
    private $httpHeader;

    /** @var State */
    private $appState;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        FailedPaymentResource $resource,
        CartRepositoryInterface $cartRepository,
        RemoteAddress $remoteAddress,
        Header $httpHeader,
        State $appState,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->resource = $resource;
        $this->cartRepository = $cartRepository;
        $this->remoteAddress = $remoteAddress;
        $this->httpHeader = $httpHeader;
        $this->appState = $appState;
        $this->logger = $logger;
    }

    /**
     * @param int|string|mixed $cartId
     * @param \Throwable $exception
     */
    public function record($cartId, \Throwable $exception): void
    {
        try {
            if (!$this->config->isEnabled()) {
                return;
            }
            $this->resource->addRecord($this->buildRow($cartId, $exception));
        } catch (\Throwable $e) {
            try {
                $this->logger->error('Could not record failed payment: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
                // Logging must never change checkout behaviour.
            }
        }
    }

    /**
     * @param int|string|mixed $cartId
     * @param \Throwable $exception
     * @return array<string, mixed>
     */
    private function buildRow($cartId, \Throwable $exception): array
    {
        $quoteId = is_numeric($cartId) ? (int)$cartId : 0;
        $row = [
            'created_at' => gmdate('Y-m-d H:i:s'),
            'store_id' => 0,
            'quote_id' => $quoteId > 0 ? $quoteId : null,
            'reserved_order_id' => '',
            'customer_id' => null,
            'is_guest' => 1,
            'customer_email' => '',
            'email_hash' => '',
            'ip' => $this->getIp(),
            'user_agent' => $this->truncate((string)$this->httpHeader->getHttpUserAgent(true), 255),
            'area' => $this->getArea(),
            'payment_method' => '',
            'amount' => null,
            'currency' => '',
            'card_type' => '',
            'card_bin' => '',
            'card_last4' => '',
            'error_message' => $this->truncate($this->cleanMessage($exception), 1000),
            'exception_class' => $this->truncate(get_class($exception), 255),
        ];

        $quote = $quoteId > 0 ? $this->loadQuote($quoteId) : null;
        if ($quote === null) {
            return $row;
        }

        $row['store_id'] = (int)$quote->getStoreId();
        $row['reserved_order_id'] = $this->truncate((string)$quote->getReservedOrderId(), 64);
        $customerId = (int)$quote->getCustomerId();
        $row['customer_id'] = $customerId > 0 ? $customerId : null;
        $row['is_guest'] = $customerId > 0 ? 0 : 1;

        $email = trim((string)$quote->getCustomerEmail());
        if ($email === '' && $quote->getBillingAddress()) {
            $email = trim((string)$quote->getBillingAddress()->getEmail());
        }
        if ($email !== '') {
            $row['email_hash'] = hash('sha256', strtolower($email));
            $row['customer_email'] = $this->truncate($this->config->isMaskEmail() ? $this->maskEmail($email) : $email, 255);
        }

        $grandTotal = $quote->getGrandTotal();
        $row['amount'] = is_numeric($grandTotal) ? (float)$grandTotal : null;
        $row['currency'] = $this->truncate((string)$quote->getQuoteCurrencyCode(), 3);

        $payment = $quote->getPayment();
        if ($payment) {
            $row['payment_method'] = $this->truncate((string)$payment->getMethod(), 128);
            $info = $payment->getAdditionalInformation();
            $info = is_array($info) ? $info : [];
            $row['card_last4'] = $this->pick($payment->getData('cc_last_4'), $info, self::LAST4_KEYS, '/^\d{4}$/');
            $row['card_bin'] = $this->pick(null, $info, self::BIN_KEYS, '/^\d{6,8}$/');
            $row['card_type'] = $this->pick($payment->getData('cc_type'), $info, self::TYPE_KEYS, '/^[A-Za-z0-9 _-]{1,32}$/');
        }

        return $row;
    }

    private function loadQuote(int $quoteId): ?Quote
    {
        try {
            $quote = $this->cartRepository->get($quoteId);
            return $quote instanceof Quote ? $quote : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Returns the first value that matches the pattern exactly, or ''.
     *
     * @param mixed $direct
     * @param array<string, mixed> $info
     * @param string[] $keys
     * @param string $pattern
     * @return string
     */
    private function pick($direct, array $info, array $keys, string $pattern): string
    {
        $candidates = [$direct];
        foreach ($keys as $key) {
            if (array_key_exists($key, $info)) {
                $candidates[] = $info[$key];
            }
        }
        foreach ($candidates as $value) {
            if (is_scalar($value)) {
                $value = trim((string)$value);
                if ($value !== '' && preg_match($pattern, $value)) {
                    return $value;
                }
            }
        }
        return '';
    }

    private function cleanMessage(\Throwable $exception): string
    {
        $message = trim((string)$exception->getMessage());
        if ($message === '') {
            $message = get_class($exception);
        }
        // A gateway that echoes a card number must not leave it in the log.
        return (string)preg_replace('/\d(?:[ -]?\d){12,18}/', '[number removed]', $message);
    }

    private function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '***';
        }
        return substr($email, 0, 1) . '***' . substr($email, $at);
    }

    private function getIp(): string
    {
        $ip = $this->remoteAddress->getRemoteAddress();
        return is_string($ip) ? $this->truncate($ip, 45) : '';
    }

    private function getArea(): string
    {
        try {
            return $this->truncate((string)$this->appState->getAreaCode(), 32);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function truncate(string $value, int $length): string
    {
        $value = trim($value);
        if (function_exists('mb_substr')) {
            return (string)mb_substr($value, 0, $length, 'UTF-8');
        }
        return substr($value, 0, $length);
    }
}
