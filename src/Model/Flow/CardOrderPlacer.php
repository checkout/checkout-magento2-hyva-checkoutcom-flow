<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Model\Flow;

use CheckoutCom\Magento2\Model\Methods\FlowMethod;
use CheckoutCom\Magento2\Model\Service\ApiOrderRollback;
use CheckoutCom\Magento2\Model\Service\ApiPaymentMethodGuard;
use CheckoutCom\Magento2\Model\Service\FlowPaymentAttemptService;
use CheckoutCom\Magento2\Model\Service\FlowSessionCurrencyGuard;
use CheckoutCom\Magento2\Model\Service\OrderHandlerService;
use CheckoutCom\Magento2\Model\Service\QuoteHandlerService;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Throwable;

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
class CardOrderPlacer
{
    public function __construct(
        private readonly FlowSessionBinder $sessionBinder,
        private readonly CheckoutSession $checkoutSession,
        private readonly FlowSessionCurrencyGuard $currencyGuard,
        private readonly ApiPaymentMethodGuard $methodGuard,
        private readonly OrderHandlerService $orderHandler,
        private readonly ApiOrderRollback $orderRollback,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EventManager $eventManager,
        private readonly LoggerInterface $logger,
        private readonly QuoteHandlerService $quoteHandler,
        private readonly CustomerSession $customerSession
    ) {
    }

    /**
     * Create the order of a card payment with the same checks and data as the core Flow controller.
     *
     * @throws LocalizedException
     */
    public function place(Quote $quote): OrderInterface
    {
        $sessionId = $this->runChecks($quote);

        $order = null;
        try {
            $order = $this->orderHandler->setMethodId(FlowMethod::CODE)->handleOrder($quote);
        } catch (Throwable $exception) {
            $this->failAfterOrderAttempt($exception, $order, $quote);
        }

        if (!$this->orderHandler->isOrder($order)) {
            throw new LocalizedException(__('The order could not be processed.'));
        }

        try {
            $order->setStatus(Order::STATE_PENDING_PAYMENT);
            $this->attachPaymentInfos($order, $sessionId);
            $this->orderRepository->save($order);
            // Not dispatched by the core order handler; observers such as the Hyvä order comment need it
            $this->eventManager->dispatch('checkout_submit_all_after', ['order' => $order, 'quote' => $quote]);
        } catch (Throwable $exception) {
            $this->failAfterOrderAttempt($exception, $order, $quote);
        }

        return $order;
    }

    /**
     * Run the pre-order checks and return the bound Flow session id. No order exists yet: no rollback.
     *
     * @throws LocalizedException
     */
    private function runChecks(Quote $quote): string
    {
        try {
            $this->assertFlowMethod($quote);
            $sessionId = $this->requireBoundSessionId($quote);
            $this->assertCurrencyUnchanged($quote, $sessionId);
            $this->assertMethodAllowed($quote);
            $this->ensureGuestEmail($quote);

            return $sessionId;
        } catch (LocalizedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->logger->error('Checkout.com Flow card order checks failed', ['exception' => $exception]);

            throw new LocalizedException(
                __('An error has occurred, please select another payment method'),
                $exception
            );
        }
    }

    /**
     * @throws LocalizedException
     */
    private function assertFlowMethod(Quote $quote): void
    {
        $method = $quote->getPayment()->getMethod();
        if ($method !== FlowMethod::CODE) {
            $this->refuse('Unexpected payment method code "' . (string) $method . '"');
        }
    }

    /**
     * @throws LocalizedException
     */
    private function requireBoundSessionId(Quote $quote): string
    {
        $sessionId = $this->sessionBinder->consumeBoundSessionId($quote);
        if ($sessionId === null) {
            $this->refuse('No Flow session is bound to the quote');
        }

        return $sessionId;
    }

    /**
     * @throws LocalizedException
     */
    private function assertCurrencyUnchanged(Quote $quote, string $sessionId): void
    {
        if ($this->currencyGuard->hasCurrencyChanged($sessionId, (string) $quote->getQuoteCurrencyCode())) {
            throw new LocalizedException(
                __('The currency has changed since payment was initialized. Please refresh the page and try again.')
            );
        }
    }

    /**
     * @throws LocalizedException
     */
    private function assertMethodAllowed(Quote $quote): void
    {
        if (!$this->methodGuard->isAllowed(FlowMethod::CODE, $quote)) {
            throw new LocalizedException(__('The payment method is not available.'));
        }
    }

    /**
     * A guest order needs an e-mail, which the core quote handler finds and writes on the quote.
     *
     * @throws LocalizedException
     */
    private function ensureGuestEmail(Quote $quote): void
    {
        $isGuest = !$this->customerSession->isLoggedIn() && $quote->getCustomerId() == null;
        if ($isGuest && !$this->quoteHandler->findEmail($quote)) {
            $this->refuse('The guest quote has no e-mail');
        }
    }

    private function attachPaymentInfos(Order $order, string $sessionId): void
    {
        $payment = $order->getPayment();
        $payment->setAdditionalInformation(FlowSessionBinder::SESSION_ID_KEY, $sessionId);

        // Lets webhooks of another attempt sharing the reference be ignored instead of cancelling this order
        $attemptId = $this->getSessionAttemptId($sessionId);
        if ($attemptId) {
            $payment->setAdditionalInformation(FlowPaymentAttemptService::ATTEMPT_ID_KEY, $attemptId);
        }
    }

    private function getSessionAttemptId(string $sessionId): ?string
    {
        $sessions = $this->checkoutSession->getFlowSessionAttemptIds() ?? [];

        return $sessions[$sessionId] ?? null;
    }

    /**
     * Log the error, roll the order back when one exists, then refuse with the generic message.
     *
     * @throws LocalizedException
     */
    private function failAfterOrderAttempt(Throwable $exception, ?OrderInterface $order, Quote $quote): never
    {
        $this->logger->error('Checkout.com Flow card order failed', ['exception' => $exception]);
        $this->rollBack($order, $quote);

        throw new LocalizedException(
            __('An error has occurred, please select another payment method'),
            $exception
        );
    }

    /**
     * The order may have been placed even if the error occurred while creating it.
     */
    private function rollBack(?OrderInterface $order, Quote $quote): void
    {
        $incrementId = '(unknown)';
        try {
            if (!$this->orderHandler->isOrder($order)) {
                $order = $this->orderRollback->findQuoteOrder($quote);
            }

            if (!$this->orderHandler->isOrder($order)) {
                return;
            }

            // The order may not be recorded in the session yet: restoreQuote() would restore a previous cart
            $incrementId = (string) $order->getIncrementId();
            $this->checkoutSession->setLastRealOrderId($order->getIncrementId());
            $this->checkoutSession->restoreQuote();

            if (!$this->orderRollback->rollbackOnError($order)) {
                $this->logger->critical('Checkout.com could not cancel order ' . $order->getIncrementId());
            }
        } catch (Throwable $rollbackException) {
            $this->logger->critical(
                'Checkout.com could not roll back the Flow card order ' . $incrementId,
                ['exception' => $rollbackException]
            );
        }
    }

    /**
     * Refuse with the generic message and keep the precise reason in the logs.
     *
     * @throws LocalizedException
     */
    private function refuse(string $reason): never
    {
        $this->logger->warning('Checkout.com Flow card order refused: ' . $reason);

        throw new LocalizedException(__('An error has occurred, please select another payment method'));
    }
}
