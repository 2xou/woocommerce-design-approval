# Changelog

## 0.1.0 — 2026-12-19

Initial release.

- Per-product "Requires design approval" setting (variations inherit from parent).
- Design upload at classic checkout (JPG/PNG/GIF/WebP/PDF, max 10 MB,
  extension + mime validation, stored via WordPress media handling).
- Custom order statuses: Awaiting design review, Design revision requested,
  Design approved.
- Admin order metabox with design thumbnails, version history, review
  history log, and Approve / Request revision / Reject actions.
- Secure tokenized revision upload link (hashed token, 14-day expiry,
  single-use, no account required).
- Block checkout orders receive an emailed upload link after ordering.
- Arabic translation included; emails in the customer's checkout language.
- HPOS compatibility declared.
