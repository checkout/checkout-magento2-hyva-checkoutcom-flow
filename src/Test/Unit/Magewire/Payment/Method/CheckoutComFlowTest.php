<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Test\Unit\Magewire\Payment\Method;

use CheckoutCom\Magento2\Provider\FlowGeneralSettings;
use CheckoutCom\Magento2HyvaCheckout\Magewire\Payment\Method\CheckoutComFlow;
use CheckoutCom\Magento2HyvaCheckout\Model\Flow\FlowSessionBinder;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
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
class CheckoutComFlowTest extends TestCase
{
    private CheckoutSession&MockObject $checkoutSession;
    private FlowSessionBinder&MockObject $sessionBinder;
    private LoggerInterface&MockObject $logger;
    private Quote&MockObject $quote;
    private CheckoutComFlow $component;

    protected function setUp(): void
    {
        $this->quote = $this->createMock(Quote::class);
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->checkoutSession->method('getQuote')->willReturn($this->quote);
        $this->sessionBinder = $this->createMock(FlowSessionBinder::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->component = new CheckoutComFlow(
            $this->checkoutSession,
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(CustomerSession::class),
            $this->createMock(FlowGeneralSettings::class),
            $this->logger,
            $this->sessionBinder
        );
    }

    public function testSetFlowSessionExposesTheBoundSessionId(): void
    {
        $this->sessionBinder->expects($this->once())->method('bind')->with($this->quote, 'ps_a');
        $this->sessionBinder->method('getBoundSessionId')->with($this->quote)->willReturn('ps_a');
        $this->logger->expects($this->never())->method('error');

        $this->component->setFlowSession('ps_a');

        $this->assertSame('ps_a', $this->component->boundFlowSessionId);
    }

    public function testAFailedBindClearsTheSessionIdOfThePreviousCall(): void
    {
        $this->component->boundFlowSessionId = 'ps_previous';
        $this->sessionBinder->method('bind')
            ->willThrowException(new LocalizedException(__('The payment session identifier is invalid.')));
        $this->sessionBinder->expects($this->never())->method('getBoundSessionId');
        $this->logger->expects($this->once())->method('error');

        $this->component->setFlowSession(['ps_a']);

        $this->assertNull($this->component->boundFlowSessionId);
    }

    public function testAQuoteSaveErrorClearsTheSessionId(): void
    {
        $this->sessionBinder->method('bind')->willThrowException(new RuntimeException('database down'));
        $this->logger->expects($this->once())->method('error');

        $this->component->setFlowSession('ps_a');

        $this->assertNull($this->component->boundFlowSessionId);
    }
}
