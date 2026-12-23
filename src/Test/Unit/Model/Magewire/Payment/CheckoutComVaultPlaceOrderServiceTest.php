<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Test\Unit\Model\Magewire\Payment;

use CheckoutCom\Magento2\Gateway\Config\Config;
use CheckoutCom\Magento2\Helper\Utilities;
use CheckoutCom\Magento2\Model\Methods\VaultMethod;
use CheckoutCom\Magento2\Model\Service\ApiHandlerService;
use CheckoutCom\Magento2\Model\Service\ApiPaymentMethodGuard;
use CheckoutCom\Magento2\Model\Service\MethodHandlerService;
use CheckoutCom\Magento2\Model\Service\OrderHandlerService;
use CheckoutCom\Magento2\Model\Service\OrderStatusHandlerService;
use CheckoutCom\Magento2HyvaCheckout\Model\Magewire\Payment\CheckoutComVaultPlaceOrderService;
use Hyva\Checkout\Model\Magewire\Payment\AbstractOrderData;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment as QuotePayment;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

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
class CheckoutComVaultPlaceOrderServiceTest extends TestCase
{
    private OrderHandlerService&MockObject $orderHandler;
    private ApiPaymentMethodGuard&MockObject $paymentMethodGuard;
    private CheckoutComVaultPlaceOrderService $service;

    protected function setUp(): void
    {
        $this->orderHandler = $this->createMock(OrderHandlerService::class);
        $this->paymentMethodGuard = $this->createMock(ApiPaymentMethodGuard::class);
        $this->service = new CheckoutComVaultPlaceOrderService(
            $this->createMock(CartManagementInterface::class),
            $this->orderHandler,
            $this->createMock(OrderStatusHandlerService::class),
            $this->createMock(MethodHandlerService::class),
            $this->createMock(ApiHandlerService::class),
            $this->createMock(OrderRepositoryInterface::class),
            $this->createMock(Utilities::class),
            $this->createMock(Config::class),
            $this->createMock(CheckoutSession::class),
            $this->createMock(LoggerInterface::class),
            $this->paymentMethodGuard,
            $this->createMock(AbstractOrderData::class)
        );
    }

    public function testRefusesWhenTheVaultMethodIsNotAllowed(): void
    {
        $quote = $this->buildQuote('hash_a');
        $this->paymentMethodGuard->expects($this->once())
            ->method('isAllowed')
            ->with(VaultMethod::CODE, $quote)
            ->willReturn(false);
        $this->orderHandler->expects($this->never())->method('setMethodId');
        $this->orderHandler->expects($this->never())->method('handleOrder');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The payment method is not available.');

        $this->service->placeOrder($quote);
    }

    public function testReachesTheOrderHandlerWhenTheVaultMethodIsAllowed(): void
    {
        $quote = $this->buildQuote('hash_a');
        $this->paymentMethodGuard->method('isAllowed')->with(VaultMethod::CODE, $quote)->willReturn(true);
        $this->orderHandler->expects($this->once())
            ->method('setMethodId')
            ->with(VaultMethod::CODE)
            ->willReturnSelf();
        $this->orderHandler->expects($this->once())
            ->method('handleOrder')
            ->with($quote)
            ->willReturn($this->createMock(Order::class));
        $this->orderHandler->method('isOrder')->willReturn(false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The order could not be created for the vault payment.');

        $this->service->placeOrder($quote);
    }

    public function testRefusesAMissingSavedCardBeforeCheckingTheMethod(): void
    {
        $this->paymentMethodGuard->expects($this->never())->method('isAllowed');
        $this->orderHandler->expects($this->never())->method('handleOrder');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('No saved card selected for the vault payment.');

        $this->service->placeOrder($this->buildQuote(''));
    }

    private function buildQuote(string $publicHash): Quote&MockObject
    {
        $payment = $this->createMock(QuotePayment::class);
        $payment->method('getAdditionalInformation')->willReturnMap([
            ['public_hash', $publicHash],
            ['cvv', ''],
        ]);
        $quote = $this->createMock(Quote::class);
        $quote->method('getPayment')->willReturn($payment);

        return $quote;
    }
}
