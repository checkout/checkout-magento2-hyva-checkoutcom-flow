<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Model\Flow;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;

/**
 * Checkout.com Magento 2 Magento2 Payment.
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
class FlowSessionBinder
{
    public const SESSION_ID_KEY = 'cko_flow_session_id';

    private const MAX_LENGTH = 128;

    public function __construct(
        private readonly CartRepositoryInterface $cartRepository
    ) {
    }

    /**
     * Store the browser's Flow session id on the quote payment; a refused id leaves none bound.
     * Mixed: the value comes straight from the browser and is validated here.
     *
     * @throws LocalizedException
     */
    public function bind(Quote $quote, mixed $sessionId): void
    {
        $payment = $quote->getPayment();
        $payment->unsAdditionalInformation(self::SESSION_ID_KEY);

        $sessionId = is_string($sessionId) ? trim($sessionId) : '';
        if ($sessionId === '' || strlen($sessionId) > self::MAX_LENGTH) {
            $this->cartRepository->save($quote);

            throw new LocalizedException(__('The payment session identifier is invalid.'));
        }

        $payment->setAdditionalInformation(self::SESSION_ID_KEY, $sessionId);
        $this->cartRepository->save($quote);
    }

    /**
     * Return and remove the bound Flow session id, so that it serves one order attempt only.
     *
     * @throws LocalizedException
     */
    public function consumeBoundSessionId(Quote $quote): ?string
    {
        $sessionId = $this->getBoundSessionId($quote);
        if ($sessionId !== null) {
            $quote->getPayment()->unsAdditionalInformation(self::SESSION_ID_KEY);
            $this->cartRepository->save($quote);
        }

        return $sessionId;
    }

    /**
     * Return the Flow payment session id stored on the quote payment, if any.
     */
    public function getBoundSessionId(Quote $quote): ?string
    {
        $sessionId = $quote->getPayment()->getAdditionalInformation(self::SESSION_ID_KEY);

        return is_string($sessionId) && $sessionId !== '' ? $sessionId : null;
    }
}
