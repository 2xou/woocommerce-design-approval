# Contributing

Thanks for helping improve WooCommerce Design Approval.

## Ways to contribute

- **Translations** — start from `languages/woocommerce-design-approval.pot`
  and open a pull request with your `.po` file.
- **Bug reports** — include WordPress/WooCommerce/PHP versions, whether you
  use classic or block checkout, and steps to reproduce.
- **Code** — small, focused pull requests are easiest to review.

## Development setup

1. A local WordPress + WooCommerce install (any stack you like).
2. Clone this repository into `wp-content/plugins/woocommerce-design-approval`.
3. Activate the plugin, tick "Requires design approval" on a test product,
   and place a test order.

Pure logic tests run without WordPress:

```bash
php tests/test-helpers.php
```

## Code guidelines

- Follow WordPress coding standards: sanitize input, escape output,
  nonces and capability checks on every action.
- Keep strings translation-ready with the `woocommerce-design-approval`
  text domain.
- Do not commit customer data, credentials, or store-specific code.
- Test both HPOS and legacy order storage when touching order code.
