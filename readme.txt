=== WooCommerce Design Approval ===
Contributors: 2xou
Tags: woocommerce, design approval, custom products, upload, print on demand
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Require customers to upload a design for custom products, review and approve it from the order screen, and request revisions with a secure link. Arabic and English.

== Description ==

WooCommerce Design Approval is for stores that sell made-to-order products — phone cases, printing, personalized gifts, embroidery — where production should only start after the merchant approves the customer's design.

= Features =

* Per-product "Requires design approval" setting (variations inherit it).
* Customers upload a design file (JPG, PNG, GIF, WebP or PDF, max 10 MB) at classic checkout, validated by extension and real mime type.
* Order statuses: Awaiting design review, Design revision requested, Design approved.
* Admin review box on the order screen with design thumbnails, version history, and Approve / Request revision / Reject actions.
* Secure, expiring, single-use revision upload link emailed to the customer — no account needed.
* Full review history log on every order.
* Arabic and English, RTL friendly, HPOS compatible.

= Block checkout =

Upload fields are shown on the classic (shortcode) checkout. Orders placed through the Checkout block are not blocked: the customer is emailed a secure upload link right after ordering and the order waits in "Awaiting design review".

== Installation ==

1. Upload the plugin via Plugins → Add New → Upload Plugin, or copy the folder into `wp-content/plugins/`.
2. Activate it (WooCommerce must be active).
3. Edit a custom product and tick "Requires design approval" in the General tab of Product data.

== Frequently Asked Questions ==

= What file types can customers upload? =

JPG, PNG, GIF, WebP and PDF, up to 10 MB each.

= Does the customer need an account to upload a revision? =

No. The revision email contains a secure link that works without an account, expires in 14 days, and can be used once.

== Changelog ==

= 0.1.0 =
* Initial release: product setting, checkout upload, review statuses, admin review box, secure revision links, Arabic and English.
