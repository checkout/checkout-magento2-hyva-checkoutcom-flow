<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Plugin\Payment;

use CheckoutCom\Magento2\Model\Methods\FlowMethod;
use CheckoutCom\Magento2\Provider\FlowGeneralSettings;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * The Flow methods (FlowMethod = checkoutcom_flow, plus its wallet subclasses
 * ApplePayFlowMethod / GooglePayFlowMethod / PaypalFlowMethod) have Hyvä renderers and must be
 * offered — but only while the Flow SDK is the active integration. In Frames mode the Flow SDK
 * is not used, so this plugin removes them from the payment list.
 *
 * Wired (see etc/frontend/di.xml) onto FlowMethod only: the three wallet subclasses extend it
 * and are intercepted through Magento plugin inheritance. Standalone/legacy methods (which have
 * no Hyvä renderer at all) are handled separately by HideNativeMethodInHyvaCheckoutPlugin.
 */
class FlowMethodPlugin
{
    public function __construct(
        private readonly FlowGeneralSettings $flowGeneralSettings,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function afterIsAvailable(
        FlowMethod $subject,
        bool $result,
        ?CartInterface $quote = null
    ): bool {
        if (!$result) {
            return false;
        }

        try {
            $websiteCode = $this->storeManager->getWebsite()->getCode();
        } catch (Throwable) {
            $websiteCode = null;
        }

        if ($this->flowGeneralSettings->useFrames($websiteCode)) {
            return false;
        }

        return $result;
    }
}
