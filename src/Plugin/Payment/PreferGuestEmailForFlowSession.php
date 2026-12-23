<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Plugin\Payment;

use CheckoutCom\Magento2\Model\Resolver\CustomerResolver;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Quote\Api\Data\CartInterface;

/**
 * Checkout.com Magento 2 Magento2 Payment.
 *
 * Hyvä Checkout saves the guest email on the quote addresses when the shopper leaves the shipping step,
 * and the core resolver prefers those addresses over the email sent by the checkout. A guest who goes
 * back and changes the email would otherwise get a Flow session, so a payment, with the previous email.
 *
 * PHP version 8
 *
 * @category  Checkout.com
 * @package   Magento2
 * @author    Checkout.com Development Team <integration@checkout.com>
 * @copyright 2010-present Checkout.com all rights reserved
 * @license   https://opensource.org/licenses/mit-license.html MIT License
 * @link      https://www.checkout.com
 */
class PreferGuestEmailForFlowSession
{
    /**
     * @param CustomerResolver $subject
     * @param CustomerInterface $result
     * @param CartInterface $quote
     * @param string|null $guestEmail Email sent by the checkout, already validated by the controller
     *
     * @return CustomerInterface
     */
    public function afterResolve(
        CustomerResolver $subject,
        CustomerInterface $result,
        CartInterface $quote,
        ?string $guestEmail = null
    ): CustomerInterface {
        if ($guestEmail === null || $guestEmail === '' || $quote->getCustomer()->getId()
            || $result->getEmail() === $guestEmail
        ) {
            return $result;
        }

        // The result can be the quote customer itself, which must keep its own email
        $customer = clone $result;
        $customer->setEmail($guestEmail);

        return $customer;
    }
}
