<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Test\Unit\Model\Magewire\Payment;

use CheckoutCom\Magento2HyvaCheckout\Model\Flow\CardOrderPlacer;
use CheckoutCom\Magento2HyvaCheckout\Model\Magewire\Payment\CheckoutComFlowPlaceOrderService;
use Hyva\Checkout\Model\Magewire\Component\Evaluation\Executable;
use Hyva\Checkout\Model\Magewire\Component\Evaluation\Success;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use Hyva\Checkout\Model\Magewire\Payment\AbstractOrderData;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Payment\Model\Info as OrderPayment;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magewirephp\Magewire\Component;
use PHPUnit\Framework\Attributes\DataProvider;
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
class CheckoutComFlowPlaceOrderServiceTest extends TestCase
{
    private CartManagementInterface&MockObject $cartManagement;
    private CardOrderPlacer&MockObject $cardOrderPlacer;
    private OrderRepositoryInterface&MockObject $orderRepository;
    private EvaluationResultFactory&MockObject $resultFactory;
    private LoggerInterface&MockObject $logger;
    private CheckoutComFlowPlaceOrderService $service;

    protected function setUp(): void
    {
        $this->cartManagement = $this->createMock(CartManagementInterface::class);
        $this->cardOrderPlacer = $this->createMock(CardOrderPlacer::class);
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->resultFactory = $this->createMock(EvaluationResultFactory::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->resultFactory->method('createExecutable')
            ->willReturnCallback(static fn (string $name): Executable => new Executable($name));
        $this->service = new CheckoutComFlowPlaceOrderService(
            $this->cartManagement,
            $this->orderRepository,
            $this->cardOrderPlacer,
            $this->logger,
            $this->createMock(AbstractOrderData::class)
        );
    }

    public function testPlaceOrderReturnsTheIdOfTheOrderCreatedByTheCardOrderPlacer(): void
    {
        $quote = $this->createMock(Quote::class);
        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn('57');
        $this->cardOrderPlacer->expects($this->once())->method('place')->with($quote)->willReturn($order);
        $this->cartManagement->expects($this->never())->method('placeOrder');

        $this->assertSame(57, $this->service->placeOrder($quote));
    }

    public function testPlaceOrderLetsARefusalPropagate(): void
    {
        $quote = $this->createMock(Quote::class);
        $this->cardOrderPlacer->method('place')
            ->willThrowException(new LocalizedException(__('The order could not be processed.')));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The order could not be processed.');

        $this->service->placeOrder($quote);
    }

    public function testCompletionWithoutOrderIsTheDefaultSuccess(): void
    {
        $success = $this->createMock(Success::class);
        $this->resultFactory->expects($this->once())->method('createSuccess')->willReturn($success);
        $this->resultFactory->expects($this->never())->method('createExecutable');

        $this->assertSame($success, $this->service->evaluateCompletion($this->resultFactory));
    }

    public function testCompletionPassesTheReferenceAndTheSessionBoundToTheOrder(): void
    {
        $this->orderRepository->expects($this->once())
            ->method('get')
            ->with(57)
            ->willReturn($this->buildOrder('000000123', 'ps_a'));

        $this->assertSame(
            [
                'name' => 'make:checkoutcom:flow-payment',
                'params' => ['orderId' => 57, 'reference' => '000000123', 'sessionId' => 'ps_a'],
            ],
            $this->evaluateArguments(57)
        );
    }

    #[DataProvider('missingSessionIds')]
    public function testCompletionPassesNoSessionWhenNoneIsBoundToTheOrder(mixed $sessionId): void
    {
        $this->orderRepository->method('get')->willReturn($this->buildOrder('000000123', $sessionId));

        $this->assertSame(
            ['orderId' => 57, 'reference' => '000000123', 'sessionId' => null],
            $this->evaluateArguments(57)['params']
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingSessionIds(): array
    {
        return [
            'absent' => [null],
            'empty string' => [''],
            'not a string' => [['ps_a']],
        ];
    }

    public function testCompletionPassesNeitherReferenceNorSessionWhenTheOrderCannotBeLoaded(): void
    {
        $this->orderRepository->method('get')
            ->willThrowException(new NoSuchEntityException(__('The entity that was requested does not exist.')));
        $this->logger->expects($this->once())->method('error');

        $this->assertSame(
            ['orderId' => 57, 'reference' => null, 'sessionId' => null],
            $this->evaluateArguments(57)['params']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluateArguments(int $orderId): array
    {
        $result = $this->service->evaluateCompletion($this->resultFactory, $orderId);
        $this->assertInstanceOf(Executable::class, $result);

        return $result->getArguments($this->createMock(Component::class));
    }

    private function buildOrder(string $incrementId, mixed $sessionId): Order&MockObject
    {
        $payment = $this->createMock(OrderPayment::class);
        $payment->method('getAdditionalInformation')
            ->with('cko_flow_session_id')
            ->willReturn($sessionId);
        $order = $this->createMock(Order::class);
        $order->method('getIncrementId')->willReturn($incrementId);
        $order->method('getPayment')->willReturn($payment);

        return $order;
    }
}
