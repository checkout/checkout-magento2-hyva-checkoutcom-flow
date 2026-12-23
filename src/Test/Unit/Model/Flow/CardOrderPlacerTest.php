<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Test\Unit\Model\Flow;

use CheckoutCom\Magento2\Model\Service\ApiOrderRollback;
use CheckoutCom\Magento2\Model\Service\ApiPaymentMethodGuard;
use CheckoutCom\Magento2\Model\Service\FlowSessionCurrencyGuard;
use CheckoutCom\Magento2\Model\Service\OrderHandlerService;
use CheckoutCom\Magento2\Model\Service\QuoteHandlerService;
use CheckoutCom\Magento2HyvaCheckout\Model\Flow\CardOrderPlacer;
use CheckoutCom\Magento2HyvaCheckout\Model\Flow\FlowSessionBinder;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\Info as OrderPayment;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Payment as QuotePayment;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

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
class CardOrderPlacerTest extends TestCase
{
    private const GENERIC_MESSAGE = 'An error has occurred, please select another payment method';

    private FlowSessionBinder&MockObject $sessionBinder;
    private CheckoutSession&MockObject $checkoutSession;
    private FlowSessionCurrencyGuard&MockObject $currencyGuard;
    private ApiPaymentMethodGuard&MockObject $methodGuard;
    private OrderHandlerService&MockObject $orderHandler;
    private ApiOrderRollback&MockObject $orderRollback;
    private OrderRepositoryInterface&MockObject $orderRepository;
    private EventManager&MockObject $eventManager;
    private LoggerInterface&MockObject $logger;
    private QuoteHandlerService&MockObject $quoteHandler;
    private CustomerSession&MockObject $customerSession;
    private Quote&MockObject $quote;
    private QuotePayment&MockObject $quotePayment;
    private Address&MockObject $billingAddress;
    private Order&MockObject $order;
    private OrderPayment&MockObject $orderPayment;
    private CardOrderPlacer $placer;

    protected function setUp(): void
    {
        $this->sessionBinder = $this->createMock(FlowSessionBinder::class);
        $this->checkoutSession = $this->getMockBuilder(CheckoutSession::class)
            ->disableOriginalConstructor()
            ->addMethods(['getFlowSessionAttemptIds', 'setLastRealOrderId'])
            ->onlyMethods(['restoreQuote'])
            ->getMock();
        $this->currencyGuard = $this->createMock(FlowSessionCurrencyGuard::class);
        $this->methodGuard = $this->createMock(ApiPaymentMethodGuard::class);
        $this->orderHandler = $this->createMock(OrderHandlerService::class);
        $this->orderRollback = $this->createMock(ApiOrderRollback::class);
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->eventManager = $this->createMock(EventManager::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->quoteHandler = $this->createMock(QuoteHandlerService::class);
        $this->customerSession = $this->createMock(CustomerSession::class);
        $this->customerSession->method('isLoggedIn')->willReturn(false);

        $this->quotePayment = $this->createMock(QuotePayment::class);
        $this->quotePayment->method('getMethod')->willReturn('checkoutcom_flow');
        $this->billingAddress = $this->createMock(Address::class);
        $this->quote = $this->createQuote($this->quotePayment, $this->billingAddress, 42);

        $this->orderPayment = $this->createMock(OrderPayment::class);
        $this->order = $this->createMock(Order::class);
        $this->order->method('getPayment')->willReturn($this->orderPayment);
        $this->order->method('getIncrementId')->willReturn('000000123');

        $this->sessionBinder->method('consumeBoundSessionId')->willReturn('ps_a');
        $this->currencyGuard->method('hasCurrencyChanged')->willReturn(false);
        $this->methodGuard->method('isAllowed')->willReturn(true);
        $this->orderHandler->method('setMethodId')->willReturnSelf();
        $this->orderHandler->method('isOrder')->willReturnCallback(static fn ($order): bool => $order instanceof Order);

        $this->placer = new CardOrderPlacer(
            $this->sessionBinder,
            $this->checkoutSession,
            $this->currencyGuard,
            $this->methodGuard,
            $this->orderHandler,
            $this->orderRollback,
            $this->orderRepository,
            $this->eventManager,
            $this->logger,
            $this->quoteHandler,
            $this->customerSession
        );
    }

    public function testRefusesAQuoteWhoseMethodIsNotTheGroupedFlowMethod(): void
    {
        $quotePayment = $this->createMock(QuotePayment::class);
        $quotePayment->method('getMethod')->willReturn('checkoutcom_flow_google_pay');
        $quote = $this->createQuote($quotePayment, $this->billingAddress, 42);
        $this->expectNoOrderSideEffects();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(self::GENERIC_MESSAGE);

        $this->placer->place($quote);
    }

    public function testRefusesWhenNoFlowSessionIsBoundToTheQuote(): void
    {
        $sessionBinder = $this->createMock(FlowSessionBinder::class);
        $sessionBinder->method('consumeBoundSessionId')->willReturn(null);
        $placer = $this->buildPlacer($sessionBinder);
        $this->expectNoOrderSideEffects();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(self::GENERIC_MESSAGE);

        $placer->place($this->quote);
    }

    public function testRefusesWhenTheCurrencyChangedWithTheCoreMessage(): void
    {
        $currencyGuard = $this->createMock(FlowSessionCurrencyGuard::class);
        $currencyGuard->expects($this->once())
            ->method('hasCurrencyChanged')
            ->with('ps_a', 'SAR')
            ->willReturn(true);
        $placer = $this->buildPlacer(null, $currencyGuard);
        $this->expectNoOrderSideEffects();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(
            'The currency has changed since payment was initialized. Please refresh the page and try again.'
        );

        $placer->place($this->quote);
    }

    public function testRefusesWhenTheMethodIsNotAllowed(): void
    {
        $methodGuard = $this->createMock(ApiPaymentMethodGuard::class);
        $methodGuard->expects($this->once())
            ->method('isAllowed')
            ->with('checkoutcom_flow', $this->quote)
            ->willReturn(false);
        $placer = $this->buildPlacer(null, null, $methodGuard);
        $this->expectNoOrderSideEffects();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The payment method is not available.');

        $placer->place($this->quote);
    }

    public function testRefusesAGuestQuoteWithoutAnyEmail(): void
    {
        $quote = $this->buildGuestQuote();
        $this->quoteHandler->expects($this->once())->method('findEmail')->with($quote)->willReturn(null);
        $this->expectNoOrderSideEffects();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(self::GENERIC_MESSAGE);

        $this->placer->place($quote);
    }

    public function testAGuestEmailFoundByTheCoreQuoteHandlerIsAccepted(): void
    {
        $quote = $this->buildGuestQuote();
        $quote->expects($this->never())->method('setCustomerEmail');
        $calls = [];
        $this->quoteHandler->expects($this->once())
            ->method('findEmail')
            ->with($quote)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'findEmail';

                return 'guest@example.com';
            });
        $this->orderHandler->expects($this->once())
            ->method('handleOrder')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'handleOrder';

                return $this->order;
            });
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);

        $this->placer->place($quote);

        $this->assertSame(['findEmail', 'handleOrder'], $calls);
    }

    public function testALoggedInSessionIsNotAGuestEvenWithoutCustomerOnTheQuote(): void
    {
        $customerSession = $this->createMock(CustomerSession::class);
        $customerSession->method('isLoggedIn')->willReturn(true);
        $placer = $this->buildPlacer(customerSession: $customerSession);
        $this->quoteHandler->expects($this->never())->method('findEmail');
        $this->orderHandler->expects($this->once())->method('handleOrder')->willReturn($this->order);
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);

        $placer->place($this->buildGuestQuote());
    }

    public function testTheBoundSessionIsConsumedBeforeTheOrderIsCreated(): void
    {
        $sessionBinder = $this->createMock(FlowSessionBinder::class);
        $sessionBinder->expects($this->never())->method('getBoundSessionId');
        $calls = [];
        $sessionBinder->expects($this->once())
            ->method('consumeBoundSessionId')
            ->with($this->quote)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'consumeBoundSessionId';

                return 'ps_a';
            });
        $this->orderHandler->expects($this->once())
            ->method('handleOrder')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'handleOrder';

                return $this->order;
            });
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);

        $this->buildPlacer($sessionBinder)->place($this->quote);

        $this->assertSame(['consumeBoundSessionId', 'handleOrder'], $calls);
    }

    public function testPlacesTheOrderAndBindsItToTheAttempt(): void
    {
        $calls = [];
        $this->orderHandler->expects($this->once())
            ->method('setMethodId')
            ->with('checkoutcom_flow')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'setMethodId';

                return $this->orderHandler;
            });
        $this->orderHandler->expects($this->once())
            ->method('handleOrder')
            ->with($this->quote)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'handleOrder';

                return $this->order;
            });
        $this->order->expects($this->once())->method('setStatus')->with('pending_payment');
        $this->order->expects($this->never())->method('setState');
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(['ps_a' => 'attempt-1']);
        $written = [];
        $this->orderPayment->method('setAdditionalInformation')
            ->willReturnCallback(function (string $key, $value) use (&$written) {
                $written[$key] = $value;

                return $this->orderPayment;
            });
        $this->orderRepository->expects($this->once())->method('save')->with($this->order);

        $result = $this->placer->place($this->quote);

        $this->assertSame($this->order, $result);
        $this->assertSame(['setMethodId', 'handleOrder'], $calls);
        $this->assertSame(['cko_flow_session_id' => 'ps_a', 'cko_attempt_id' => 'attempt-1'], $written);
    }

    public function testPlacesTheOrderWithoutAttemptIdWhenTheSessionIsUnknown(): void
    {
        $this->orderHandler->method('handleOrder')->willReturn($this->order);
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);
        $written = [];
        $this->orderPayment->method('setAdditionalInformation')
            ->willReturnCallback(function (string $key, $value) use (&$written) {
                $written[$key] = $value;

                return $this->orderPayment;
            });
        $this->orderRepository->expects($this->once())->method('save')->with($this->order);

        $result = $this->placer->place($this->quote);

        $this->assertSame($this->order, $result);
        $this->assertSame(['cko_flow_session_id' => 'ps_a'], $written);
    }

    public function testRollsBackWhenAnErrorOccursAfterTheOrderIsCreated(): void
    {
        $this->orderHandler->method('handleOrder')->willReturn($this->order);
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);
        $this->orderRepository->method('save')->willThrowException(new RuntimeException('database down'));
        $calls = [];
        $this->checkoutSession->expects($this->once())
            ->method('setLastRealOrderId')
            ->with('000000123')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'setLastRealOrderId';

                return $this->checkoutSession;
            });
        $this->checkoutSession->expects($this->once())
            ->method('restoreQuote')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'restoreQuote';

                return true;
            });
        $this->orderRollback->expects($this->once())
            ->method('rollbackOnError')
            ->with($this->order)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'rollbackOnError';

                return true;
            });

        try {
            $this->placer->place($this->quote);
            $this->fail('A LocalizedException was expected.');
        } catch (LocalizedException $exception) {
            $this->assertSame(self::GENERIC_MESSAGE, $exception->getMessage());
        }

        $this->assertSame(['setLastRealOrderId', 'restoreQuote', 'rollbackOnError'], $calls);
    }

    public function testALoggedInCustomerQuoteIsNotTouched(): void
    {
        $this->quote->expects($this->never())->method('setCustomerEmail');
        $this->quoteHandler->expects($this->never())->method('findEmail');
        $this->orderHandler->method('handleOrder')->willReturn($this->order);
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);

        $this->placer->place($this->quote);
    }

    public function testDispatchesTheCheckoutSubmitAllAfterEventAfterTheOrderIsSaved(): void
    {
        $this->orderHandler->method('handleOrder')->willReturn($this->order);
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);
        $calls = [];
        $this->orderRepository->method('save')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'save';

            return $this->order;
        });
        $this->eventManager->expects($this->once())
            ->method('dispatch')
            ->with('checkout_submit_all_after', ['order' => $this->order, 'quote' => $this->quote])
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'dispatch';
            });

        $this->placer->place($this->quote);

        $this->assertSame(['save', 'dispatch'], $calls);
    }

    public function testAnUnexpectedErrorInAPreOrderCheckBecomesTheGenericRefusal(): void
    {
        $methodGuard = $this->createMock(ApiPaymentMethodGuard::class);
        $methodGuard->method('isAllowed')->willThrowException(new RuntimeException('guard broke'));
        $placer = $this->buildPlacer(null, null, $methodGuard);
        $this->expectNoOrderSideEffects();
        $this->logger->expects($this->once())->method('error');

        try {
            $placer->place($this->quote);
            $this->fail('A LocalizedException was expected.');
        } catch (LocalizedException $exception) {
            $this->assertSame(self::GENERIC_MESSAGE, $exception->getMessage());
        }
    }

    public function testRefusesWithTheCoreMessageWhenTheHandlerReturnsNoOrder(): void
    {
        $orderHandler = $this->createMock(OrderHandlerService::class);
        $orderHandler->method('setMethodId')->willReturnSelf();
        $orderHandler->method('handleOrder')->willReturn($this->order);
        $orderHandler->method('isOrder')->willReturn(false);
        $placer = new CardOrderPlacer(
            $this->sessionBinder,
            $this->checkoutSession,
            $this->currencyGuard,
            $this->methodGuard,
            $orderHandler,
            $this->orderRollback,
            $this->orderRepository,
            $this->eventManager,
            $this->logger,
            $this->quoteHandler,
            $this->customerSession
        );
        $this->checkoutSession->expects($this->never())->method('restoreQuote');
        $this->orderRollback->expects($this->never())->method('rollbackOnError');
        $this->orderRepository->expects($this->never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The order could not be processed.');

        $placer->place($this->quote);
    }

    public function testRollsBackTheOrderFoundByTheFallbackWhenTheHandlerThrows(): void
    {
        $this->orderHandler->method('handleOrder')->willThrowException(new RuntimeException('handler broke'));
        $this->orderRollback->expects($this->once())->method('findQuoteOrder')->with($this->quote)
            ->willReturn($this->order);
        $calls = [];
        $this->checkoutSession->expects($this->once())->method('setLastRealOrderId')->with('000000123')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'setLastRealOrderId';

                return $this->checkoutSession;
            });
        $this->checkoutSession->expects($this->once())->method('restoreQuote')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'restoreQuote';

                return true;
            });
        $this->orderRollback->expects($this->once())->method('rollbackOnError')->with($this->order)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'rollbackOnError';

                return true;
            });

        try {
            $this->placer->place($this->quote);
            $this->fail('A LocalizedException was expected.');
        } catch (LocalizedException $exception) {
            $this->assertSame(self::GENERIC_MESSAGE, $exception->getMessage());
        }

        $this->assertSame(['setLastRealOrderId', 'restoreQuote', 'rollbackOnError'], $calls);
    }

    public function testALoggedRollbackFailureKeepsTheOriginalError(): void
    {
        $original = new RuntimeException('database down');
        $this->orderHandler->method('handleOrder')->willReturn($this->order);
        $this->checkoutSession->method('getFlowSessionAttemptIds')->willReturn(null);
        $this->orderRepository->method('save')->willThrowException($original);
        $this->orderRollback->method('rollbackOnError')->willThrowException(new RuntimeException('rollback broke'));
        $this->logger->expects($this->once())
            ->method('critical')
            ->with($this->stringContains('000000123'));

        try {
            $this->placer->place($this->quote);
            $this->fail('A LocalizedException was expected.');
        } catch (LocalizedException $exception) {
            $this->assertSame(self::GENERIC_MESSAGE, $exception->getMessage());
            $this->assertSame($original, $exception->getPrevious());
        }
    }

    private function expectNoOrderSideEffects(): void
    {
        $this->orderHandler->expects($this->never())->method('handleOrder');
        $this->checkoutSession->expects($this->never())->method('restoreQuote');
        $this->orderRollback->expects($this->never())->method('rollbackOnError');
        $this->eventManager->expects($this->never())->method('dispatch');
    }

    private function buildPlacer(
        ?FlowSessionBinder $sessionBinder = null,
        ?FlowSessionCurrencyGuard $currencyGuard = null,
        ?ApiPaymentMethodGuard $methodGuard = null,
        ?CustomerSession $customerSession = null
    ): CardOrderPlacer {
        return new CardOrderPlacer(
            $sessionBinder ?? $this->sessionBinder,
            $this->checkoutSession,
            $currencyGuard ?? $this->currencyGuard,
            $methodGuard ?? $this->methodGuard,
            $this->orderHandler,
            $this->orderRollback,
            $this->orderRepository,
            $this->eventManager,
            $this->logger,
            $this->quoteHandler,
            $customerSession ?? $this->customerSession
        );
    }

    private function buildGuestQuote(): Quote&MockObject
    {
        return $this->createQuote($this->quotePayment, $this->billingAddress, null);
    }

    private function createQuote(QuotePayment $payment, Address $billingAddress, ?int $customerId): Quote&MockObject
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->addMethods(['getQuoteCurrencyCode', 'getCustomerId', 'getCustomerEmail', 'setCustomerEmail'])
            ->onlyMethods(['getPayment', 'getBillingAddress'])
            ->getMock();
        $quote->method('getPayment')->willReturn($payment);
        $quote->method('getBillingAddress')->willReturn($billingAddress);
        $quote->method('getQuoteCurrencyCode')->willReturn('SAR');
        $quote->method('getCustomerId')->willReturn($customerId);

        return $quote;
    }
}
