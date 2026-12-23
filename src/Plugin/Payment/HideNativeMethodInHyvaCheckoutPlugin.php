<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Plugin\Payment;

use CheckoutCom\Magento2\Model\Methods\AbstractMethod;
use Magento\Framework\App\RequestInterface;
use Magento\Quote\Api\Data\CartInterface;

/**
 * The standalone/legacy Checkout.com payment methods (card frames, Klarna, APM/iDEAL,
 * Google Pay, Apple Pay, PayPal) have no Hyvä renderer in either integration mode: with Flow
 * they are offered inside the Flow widget rather than as standalone Magento methods, and with
 * Frames they are not supported by this Hyvä Checkout module at all. The SDK setting only ever
 * holds one of those two values, so in a Hyvä checkout context these methods are never
 * renderable — leaving them selectable would let a shopper place an order that never reaches
 * Checkout.com and stays "pending". This single plugin therefore removes them from the Hyvä
 * payment list unconditionally whenever the request is in the Hyvä checkout context.
 *
 * It is wired (see etc/frontend/di.xml) onto each concrete legacy method class individually —
 * never onto AbstractMethod — so the Flow methods (FlowMethod and its wallet subclasses) and
 * Vault, which do have Hyvä renderers, are left untouched. The Flow methods' own Frames-mode
 * hiding is handled separately by FlowMethodPlugin.
 *
 * Scope is intentionally limited to the Hyvä checkout request context (see
 * isHyvaCheckoutRequest): Luma already restricts methods at the Knockout renderer layer
 * (common/view/payment/method-selector.js), and decoupled/REST consumers
 * (e.g. GET /V1/carts/:id/payment-methods) are out of this module's scope.
 */
class HideNativeMethodInHyvaCheckoutPlugin
{
    private const HYVA_CONTEXT_ACTION_PREFIXES = ['hyva_checkout_', 'magewire_'];

    public function __construct(
        private readonly RequestInterface $request
    ) {
    }

    public function afterIsAvailable(
        AbstractMethod $subject,
        bool $result,
        ?CartInterface $quote = null
    ): bool {
        if (!$result) {
            return false;
        }

        if ($this->isHyvaCheckoutRequest()) {
            return false;
        }

        return $result;
    }

    private function isHyvaCheckoutRequest(): bool
    {
        $actionName = (string)$this->request->getFullActionName();
        foreach (self::HYVA_CONTEXT_ACTION_PREFIXES as $prefix) {
            if (str_starts_with($actionName, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
