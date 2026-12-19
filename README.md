# WooCommerce Design Approval

Require customers to upload a design for custom products, review and approve
it from the WooCommerce order screen, and request revisions through a secure
upload link — in Arabic and English.

Built for stores that sell made-to-order products: phone cases, printing,
personalized gifts, embroidery, and similar custom work where production
should only start after the merchant approves the customer's design.

## Features

- **Per-product setting** — tick "Requires design approval" on any product
  (variations inherit it from the parent product).
- **Checkout upload** — customers must upload a design file (JPG, PNG, GIF,
  WebP or PDF, max 10 MB) for each design-required item at classic checkout.
  Files are validated by extension and real mime type and stored through
  WordPress media handling.
- **Review workflow statuses** — orders move through *Awaiting design
  review* → *Design approved* / *Design revision requested*, with filters in
  the admin order list.
- **Admin review box** — design thumbnails, full version history, and
  Approve / Request revision (with a note) / Reject & cancel (with a reason)
  actions on the order screen.
- **Secure revision link** — when a revision is requested, the customer is
  emailed a tokenized link (token stored hashed, expires in 14 days,
  single-use) to upload a revised design without an account. The order then
  returns to *Awaiting design review*.
- **Review history log** — every upload, approval, revision request and
  rejection is recorded on the order with who, when, note and version.
- **Arabic + English** — full Arabic translation included, RTL-friendly
  styles, emails sent in the customer's checkout language where known.
- **HPOS compatible** — works with WooCommerce High-Performance Order Storage.

## Requirements

- WordPress 6.0+
- WooCommerce 7.0+
- PHP 7.4+

## Installation

1. Upload the plugin ZIP via **Plugins → Add New → Upload Plugin**, or copy
   the `woocommerce-design-approval` folder into `wp-content/plugins/`.
2. Activate the plugin (WooCommerce must be active).
3. Edit a custom product and tick **Requires design approval** in the
   General tab of Product data.

## How it works

1. Customer adds a design-required product to the cart and uploads their
   design at checkout.
2. After checkout/payment the order moves to **Awaiting design review** and
   the store admin is emailed.
3. The merchant reviews the design on the order screen:
   - **Approve** → order becomes *Design approved*, customer is emailed.
     Move it to Processing when production starts.
   - **Request revision** → customer is emailed your note plus a secure
     upload link; their new upload becomes the next design version and the
     order returns to *Awaiting design review*.
   - **Reject & cancel** → order is cancelled and the customer is emailed
     your reason (refunds are handled manually as usual).

## Known limitations (v0.1.0)

- **Block checkout**: upload fields are shown on the classic (shortcode)
  checkout. Orders placed through the Checkout block are not blocked; instead
  the customer is emailed a secure upload link right after ordering and the
  order waits in *Awaiting design review*. Native block support is planned.
- Uploaded designs live in the WordPress uploads directory as private
  attachments. Like all WordPress uploads, the file URL is reachable by
  anyone who knows it (URLs contain a random component via WordPress file
  naming only if your server adds one). If designs are highly sensitive,
  protect the uploads directory at server level.
- One design file per cart item; multi-file designs are planned.

## Development

- Pure logic tests (tokens, status transitions, file types) run without
  WordPress: `php tests/test-helpers.php`
- Translations: `languages/woocommerce-design-approval.pot`, Arabic in
  `languages/woocommerce-design-approval-ar.po` (compiled to `.mo` during the release build).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

---

# اعتماد التصميم لـ WooCommerce (العربية)

إضافة لمتاجر المنتجات المخصصة: العميل يرفع تصميمه عند إتمام الطلب،
والتاجر يراجعه من شاشة الطلب ويعتمده أو يطلب تعديله أو يرفضه، قبل بدء التنفيذ.

## المزايا

- إعداد لكل منتج: «يتطلب اعتماد تصميم» (تنطبق على كل التنويعات).
- رفع التصميم عند إتمام الطلب (JPG أو PNG أو GIF أو WebP أو PDF، بحد أقصى
  10 ميغابايت) مع التحقق من نوع الملف الحقيقي.
- حالات طلب واضحة: «بانتظار مراجعة التصميم»، «طلب تعديل التصميم»،
  «تم اعتماد التصميم».
- صندوق مراجعة في شاشة الطلب يعرض التصميم وكل النسخ السابقة وسجل المراجعة.
- عند طلب تعديل يصل العميل رابط رفع آمن بالبريد يعمل بدون حساب، وينتهي
  خلال 14 يومًا ويُستخدم مرة واحدة.
- واجهة وبريد بالعربية والإنجليزية، ودعم RTL، وتوافق مع HPOS.

## ملاحظات

- حقول الرفع تظهر في صفحة إتمام الطلب الكلاسيكية. طلبات صفحة الدفع
  بالبلوكات (Block Checkout) لا تُمنع؛ يصل العميل رابط رفع آمن بعد الطلب
  وينتظر الطلب في حالة «بانتظار مراجعة التصميم».
- الترخيص: GPL-2.0-or-later.
