<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Test\Unit\Model\Flow;

use CheckoutCom\Magento2HyvaCheckout\Model\Flow\FlowSessionBinder;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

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
class FlowSessionBinderTest extends TestCase
{
    private CartRepositoryInterface&MockObject $cartRepository;
    private Quote&MockObject $quote;
    private Payment&MockObject $payment;
    private FlowSessionBinder $binder;

    protected function setUp(): void
    {
        $this->cartRepository = $this->createMock(CartRepositoryInterface::class);
        $this->payment = $this->createMock(Payment::class);
        $this->quote = $this->createMock(Quote::class);
        $this->quote->method('getPayment')->willReturn($this->payment);
        $this->binder = new FlowSessionBinder($this->cartRepository);
    }

    public function testBindStoresTheSessionIdOnTheQuotePaymentAndSavesTheQuote(): void
    {
        $calls = [];
        $this->payment->expects($this->once())
            ->method('unsAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'unset';

                return $this->payment;
            });
        $this->payment->expects($this->once())
            ->method('setAdditionalInformation')
            ->with('cko_flow_session_id', 'ps_2abc')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'set';

                return $this->payment;
            });
        $this->cartRepository->expects($this->once())
            ->method('save')
            ->with($this->quote)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'save';
            });

        $this->binder->bind($this->quote, 'ps_2abc');

        $this->assertSame(['unset', 'set', 'save'], $calls);
    }

    public function testBindTrimsTheSessionId(): void
    {
        $this->payment->expects($this->once())
            ->method('setAdditionalInformation')
            ->with('cko_flow_session_id', 'ps_2abc');

        $this->binder->bind($this->quote, "  ps_2abc \n");
    }

    #[DataProvider('invalidSessionIds')]
    public function testRejectsInvalidSessionIdsAndRemovesThePreviousOne(mixed $sessionId): void
    {
        $calls = [];
        $this->payment->expects($this->once())
            ->method('unsAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'unset';

                return $this->payment;
            });
        $this->payment->expects($this->never())->method('setAdditionalInformation');
        $this->cartRepository->expects($this->once())
            ->method('save')
            ->with($this->quote)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'save';
            });

        try {
            $this->binder->bind($this->quote, $sessionId);
            $this->fail('A LocalizedException was expected.');
        } catch (LocalizedException) {
            $this->assertSame(['unset', 'save'], $calls);
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidSessionIds(): array
    {
        return [
            'empty string' => [''],
            'blank string' => ['   '],
            'null' => [null],
            'array' => [['ps_2abc']],
            'integer' => [42],
            'too long' => [str_repeat('a', 129)],
        ];
    }

    public function testGetBoundSessionIdReturnsNullWhenNothingIsBound(): void
    {
        $this->payment->method('getAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturn(null);

        $this->assertNull($this->binder->getBoundSessionId($this->quote));
    }

    public function testGetBoundSessionIdReturnsTheStoredValue(): void
    {
        $this->payment->method('getAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturn('ps_2abc');

        $this->assertSame('ps_2abc', $this->binder->getBoundSessionId($this->quote));
    }

    public function testConsumeReturnsTheBoundIdAndRemovesItFromTheQuote(): void
    {
        $calls = [];
        $this->payment->method('getAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturn('ps_2abc');
        $this->payment->expects($this->once())
            ->method('unsAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'unset';

                return $this->payment;
            });
        $this->cartRepository->expects($this->once())
            ->method('save')
            ->with($this->quote)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'save';
            });

        $this->assertSame('ps_2abc', $this->binder->consumeBoundSessionId($this->quote));
        $this->assertSame(['unset', 'save'], $calls);
    }

    public function testConsumeReturnsNullAndSavesNothingWhenNothingIsBound(): void
    {
        $this->payment->method('getAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturn(null);
        $this->payment->expects($this->never())->method('unsAdditionalInformation');
        $this->cartRepository->expects($this->never())->method('save');

        $this->assertNull($this->binder->consumeBoundSessionId($this->quote));
    }
}
