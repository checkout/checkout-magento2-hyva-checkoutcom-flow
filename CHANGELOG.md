# Changelog

All notable changes to `checkoutcom/module-magento-hyva-checkout` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.3.0] - 2026-12-22

Version 1.2.0 was not published: its changes are part of this release.

- Compatibility with `checkoutcom/magento2` 7.6.4 and PHP 8.5.
- Saved card orders check that the payment method is available, like the core checkout.
- Alternative payment methods paid from their Flow button (BLIK, P24...) require the terms and conditions, like cards and wallets.
- Card orders are placed through the core order handler and are bound to their Flow session.
- Wallet and alternative payment orders are bound to their Flow session.
- The guest email is sent to the Flow session, which is refreshed when the email changes.
- The checkout no longer needs `checkoutcom/module-magento-hyva` to be installed. The browser console logs follow the Checkout.com debug and console logging settings, instead of the Magento developer mode.

## [1.1.0] - 2026-09-28

- Compatibility with Hyvä 1.5.2 and checkout agreements validation on Apple Pay and Google Pay payments.

## [1.0.0] - 2026-07-24

- Initial release: Flow integration for Hyvä Checkout, compatible with `checkoutcom/magento2` 7.4.0.
