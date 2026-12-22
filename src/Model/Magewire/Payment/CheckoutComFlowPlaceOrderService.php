<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Model\Magewire\Payment;

use CheckoutCom\Magento2HyvaCheckout\Model\Flow\CardOrderPlacer;
use CheckoutCom\Magento2HyvaCheckout\Model\Flow\FlowSessionBinder;
use Exception;
use Hyva\Checkout\Model\Magewire\Component\Evaluation\Executable;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultFactory;
use Hyva\Checkout\Model\Magewire\Component\EvaluationResultInterface;
use Hyva\Checkout\Model\Magewire\Payment\AbstractOrderData;
use Hyva\Checkout\Model\Magewire\Payment\AbstractPlaceOrderService;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\OrderRepositoryInterface;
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
class CheckoutComFlowPlaceOrderService extends AbstractPlaceOrderService
{
    public const FLOW_EXECUTABLE_NAME = 'make:checkoutcom:flow-payment';

    public function __construct(
        CartManagementInterface $cartManagement,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CardOrderPlacer $cardOrderPlacer,
        private readonly LoggerInterface $logger,
        ?AbstractOrderData $orderData = null
    ) {
        parent::__construct($cartManagement, $orderData);
    }

    /**
     * Create the order through the card order placer; Hyva Checkout shows a refusal to the shopper.
     *
     * @throws LocalizedException
     */
    public function placeOrder(Quote $quote): int
    {
        return (int)$this->cardOrderPlacer->place($quote)->getEntityId();
    }

    /**
     * The Flow SDK handles the redirect to verifyfloworder via onPaymentCompleted after 3DS.
     * Returning true here would cause Magewire to push a PlaceOrderRedirect to checkout/onepage/success
     * before the payment is processed.
     */
    public function canRedirect(): bool
    {
        return false;
    }

    public function evaluateCompletion(
        EvaluationResultFactory $resultFactory,
        ?int $orderId = null
    ): EvaluationResultInterface
    {
        if ($orderId === null) {
            return parent::evaluateCompletion($resultFactory, $orderId);
        }

        /** @var Executable $executable */
        $executable = $resultFactory->createExecutable(self::FLOW_EXECUTABLE_NAME);
        $executable->withParams($this->buildExecutableParams($orderId));

        return $executable;
    }

    private function buildExecutableParams(int $orderId): array
    {
        $params = ['orderId' => $orderId];

        try {
            $order = $this->orderRepository->get($orderId);
            $params['reference'] = (string)$order->getIncrementId();
            $sessionId = $order->getPayment()?->getAdditionalInformation(FlowSessionBinder::SESSION_ID_KEY);
            $params['sessionId'] = is_string($sessionId) && $sessionId !== '' ? $sessionId : null;
        } catch (Exception $exception) {
            $this->logger->error(
                'Checkout.com Flow could not read the order before the payment',
                ['order_id' => $orderId, 'exception' => $exception]
            );
            $params['reference'] = $params['reference'] ?? null;
            $params['sessionId'] = $params['sessionId'] ?? null;
        }

        return $params;
    }
}
