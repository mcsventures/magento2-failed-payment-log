# Changelog

## 1.0.1 - 2026-12-18
- Fixed: clicking an entry in the Top IP addresses, Top emails or Top carts lists on the Failed Payments page kept the other active filters, so the list could show fewer rows than the count next to the link (for example 0 rows for a cart with 2 failures while an IP filter was set). Each link now filters by that one value only and keeps the selected period.

## 1.0.0 - 2026-12-15
- First release.
- Record every failed order placement in the `mconnect_failed_payment_log` table: time, store, quote ID, reserved order number, customer ID or guest, email (masked by default) and its SHA-256 hash, IP address, user agent, area, payment method, amount and currency, error message and exception class.
- Card type, BIN and last 4 digits only when the payment method already put them on the quote payment. Full card numbers and CVV are never read; long digit runs are removed from error messages.
- One plugin on `Magento\Quote\Api\CartManagementInterface::placeOrder()`, so the Luma checkout, REST order endpoints and GraphQL `placeOrder` are all covered. The original exception is rethrown unchanged.
- Admin page Sales > Operations > Failed Payments with period, IP, email, quote ID and payment method filters, top 10 IPs, emails and carts, 50 rows per page.
- Spike alert email when the store reaches 10 failures in 15 minutes (configurable), at most once per 60 minutes.
- Daily cron job that deletes rows older than 30 days (configurable), in batches.
- Errors are written to `var/log/failed_payment_log.log` and never change checkout behaviour.
