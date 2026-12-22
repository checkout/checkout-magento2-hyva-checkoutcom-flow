<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap: Composer or MAGENTO_AUTOLOAD autoloader, with the repository sources loaded first.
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

$repositoryRoot = dirname(__DIR__, 2);

$autoload = $repositoryRoot . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $autoload = (string) getenv('MAGENTO_AUTOLOAD');
}
if ($autoload === '' || !is_file($autoload)) {
    throw new RuntimeException('No autoloader found: run composer install or set MAGENTO_AUTOLOAD.');
}
require $autoload;

$registerPsr4 = static function (string $prefix, string $directory): void {
    $directory = rtrim($directory, '/') . '/';
    spl_autoload_register(
        static function (string $class) use ($prefix, $directory): void {
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        },
        true,
        true
    );
};

$registerPsr4('CheckoutCom\\Magento2HyvaCheckout\\', $repositoryRoot . '/src');

$coreSource = (string) getenv('CKO_CORE_SRC');
if ($coreSource !== '') {
    $registerPsr4('CheckoutCom\\Magento2\\', $coreSource);
}
