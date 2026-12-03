<?php
declare(strict_types=1);

namespace Mconnect\FailedPaymentLog\Plugin;

use Magento\Quote\Api\CartManagementInterface;
use Mconnect\FailedPaymentLog\Model\FailureRecorder;

/**
 * Wraps CartManagementInterface::placeOrder(), which every storefront checkout path calls:
 * Luma checkout (payment-information REST), REST /order endpoints and GraphQL placeOrder.
 * On success it does nothing. On failure it records one row and rethrows the same exception object.
 */
class CartManagementPlugin
{
    /** @var FailureRecorder */
    private $recorder;

    public function __construct(FailureRecorder $recorder)
    {
        $this->recorder = $recorder;
    }

    /**
     * @param CartManagementInterface $subject
     * @param callable $proceed
     * @param int|string $cartId
     * @param \Magento\Quote\Api\Data\PaymentInterface|null $paymentMethod
     * @return int
     * @throws \Throwable
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundPlaceOrder(CartManagementInterface $subject, callable $proceed, $cartId, $paymentMethod = null)
    {
        try {
            return $proceed($cartId, $paymentMethod);
        } catch (\Throwable $e) {
            $this->recorder->record($cartId, $e);
            throw $e;
        }
    }
}
