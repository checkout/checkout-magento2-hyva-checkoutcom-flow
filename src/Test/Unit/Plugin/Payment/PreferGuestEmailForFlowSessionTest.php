<?php

declare(strict_types=1);

namespace CheckoutCom\Magento2HyvaCheckout\Test\Unit\Plugin\Payment;

use CheckoutCom\Magento2\Model\Resolver\CustomerResolver;
use CheckoutCom\Magento2HyvaCheckout\Plugin\Payment\PreferGuestEmailForFlowSession;
use Magento\Customer\Model\Data\Customer;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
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
class PreferGuestEmailForFlowSessionTest extends TestCase
{
    private const SAVED_EMAIL = 'first@example.com';
    private const TYPED_EMAIL = 'second@example.com';

    private CustomerResolver $resolver;
    private PreferGuestEmailForFlowSession $plugin;

    protected function setUp(): void
    {
        $this->resolver = $this->createMock(CustomerResolver::class);
        $this->plugin = new PreferGuestEmailForFlowSession();
    }

    public function testAGuestGetsTheEmailSentByTheCheckoutInsteadOfTheSavedOne(): void
    {
        $resolved = $this->customer(self::SAVED_EMAIL);

        $result = $this->plugin->afterResolve($this->resolver, $resolved, $this->quote(null), self::TYPED_EMAIL);

        $this->assertSame(self::TYPED_EMAIL, $result->getEmail());
        $this->assertSame('Jane', $result->getFirstname());
        $this->assertSame(self::SAVED_EMAIL, $resolved->getEmail(), 'The resolved customer must not be changed');
    }

    /**
     * @return array<string, array{?int, ?string}>
     */
    public static function unchangedCases(): array
    {
        return [
            'no email sent' => [null, null],
            'empty email sent' => [null, ''],
            'same email' => [null, self::SAVED_EMAIL],
            'logged in customer' => [42, self::TYPED_EMAIL],
        ];
    }

    #[DataProvider('unchangedCases')]
    public function testTheResolvedCustomerIsKept(?int $customerId, ?string $guestEmail): void
    {
        $resolved = $this->customer(self::SAVED_EMAIL);

        $result = $this->plugin->afterResolve($this->resolver, $resolved, $this->quote($customerId), $guestEmail);

        $this->assertSame($resolved, $result);
        $this->assertSame(self::SAVED_EMAIL, $result->getEmail());
    }

    private function quote(?int $customerId): Quote
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getId')->willReturn($customerId);
        $quote = $this->createMock(Quote::class);
        $quote->method('getCustomer')->willReturn($customer);

        return $quote;
    }

    private function customer(string $email): Customer
    {
        $customer = $this->getMockBuilder(Customer::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $customer->setFirstname('Jane');
        $customer->setEmail($email);

        return $customer;
    }
}
