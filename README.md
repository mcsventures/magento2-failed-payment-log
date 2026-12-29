# Magento 2 Failed Payment Log

Free Magento 2 module from M-Connect Media. It keeps a searchable list of failed order and payment attempts in your admin, with the IP address, email, cart, payment method, amount and error for each one, and emails you when failures pile up. Card-testing attacks then show up in Magento, not first on your payment gateway invoice.

- Product page: [mconnectmedia.com/magento-2-failed-payment-log.html](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)
- Background and manual checks: [How to spot a Magento card testing attack](https://www.mconnectmedia.com/blog/magento-card-testing-attack/)

## The problem

Card testers run bots against your checkout with lists of stolen card numbers. Most attempts are declined. A declined payment does not create an order, so the Magento order grid stays empty while the gateway charges you a fee for every authorization attempt and your decline rate climbs.

Magento itself writes "Placing an Order failed" lines to `var/log/exception.log` and, for many card gateways, sends one "Payment Transaction Failed" email per decline. There is no list you can filter by IP address or email, no count per cart, and no warning when failures suddenly jump from two a day to two hundred an hour.

## What this module does

- Wraps `Magento\Quote\Api\CartManagementInterface::placeOrder()` with one plugin. Every storefront checkout path ends there: the Luma checkout (`/V1/guest-carts/:cartId/payment-information` and `/V1/carts/mine/payment-information`), the REST order endpoints (`/V1/guest-carts/:cartId/order`, `/V1/carts/mine/order`) and the GraphQL `placeOrder` mutation.
- When placing the order throws an exception, it writes one row to `mconnect_failed_payment_log` and rethrows the same exception object. The shopper sees the same message, REST and GraphQL return the same error. On success the plugin does nothing at all.
- Each row holds: time, store, quote ID, reserved order number, customer ID or guest, email, IP address, user agent, area (`frontend`, `webapi_rest`, `graphql`), payment method code, grand total and currency, error message and exception class.
- Emails are masked by default (`j***@example.com`). A SHA-256 hash of the full address is stored too, so you can still filter and count by email.
- Card type, BIN (6 to 8 digits) and last 4 digits are stored only when the payment method already put them on the quote payment (`cc_type`, `cc_last_4` or common `additional_information` keys). The module never reads `cc_number` or the CVV, and it replaces any run of 13 to 19 digits in the error text with `[number removed]`.
- **Admin page** Sales > Operations > Failed Payments: filter by period (24 hours, 7 days, 30 days, all), IP address, email, quote ID and payment method code. Top 10 IP addresses, emails and carts for the period, each one a link to its rows. 50 rows per page, newest first. The user agent shows when you hover over the IP address.
- **Spike alert.** A cron job runs every 5 minutes. When the whole store reaches 10 failures within 15 minutes, it emails the count, the number of distinct IP addresses and carts, the top 5 IP addresses, emails and payment methods. After an email it waits 60 minutes before it sends another. The last alert time is kept in the `flag` table, so a cache flush does not reset it.
- A daily cron job deletes rows older than 30 days, 1,000 at a time.

Errors inside the module are caught and written to `var/log/failed_payment_log.log`. A full disk or a broken mail server never changes what happens at checkout.

<!-- mcm-screenshots:start -->
## Video guide

[![Failed Payment Log for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Failed Payment Log for Magento 2: Failed payments with the top IPs, emails and carts](docs/failed-payments-list.png)
*Failed payments with the top IPs, emails and carts* Every failed order placement is logged. The top lists show at a glance whether one IP, one email or one cart is behind most of the failures, which is how card testing looks.

![Failed Payment Log for Magento 2: All attempts from one IP](docs/failed-payments-by-ip.png)
*All attempts from one IP* Click an IP to see only its attempts, with the masked email, cart, payment method, amount, source and the exact error the customer got.

![Failed Payment Log for Magento 2: The full log for a period](docs/failed-payments-full-page.png)
*The full log for a period* Below the top lists, each attempt has its own row, newest first. Emails are stored masked by default, and filtering by full address still works.

![Failed Payment Log for Magento 2: Settings](docs/settings.png)
*Settings* Logging and email masking are on by default. Set the spike alert threshold, time window and pause between alerts so you hear about an attack within minutes.

![Failed Payment Log for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## What it does not do

- It does not block, slow down or challenge anyone. To stop an attack, turn on Magento's own tools: rate limiting for placing orders (Stores > Configuration > Sales > Sales > Rate limiting, Magento 2.4.7 and later) and the CAPTCHA form "Checkout/Placing Order" (Stores > Configuration > Customers > Customer Configuration > CAPTCHA). This module tells you when you need them and whether they worked.
- Flows that do not call `placeOrder()` are not logged: the PayPal Express review page, orders created in the admin, and multishipping checkout.
- Attempts that fail before `placeOrder()` runs are not logged, for example a request refused by the core rate limiter or CAPTCHA, or a payment method rejected while the payment information is saved.
- Payment pages hosted by the gateway that redirect back after a decline, without an exception in Magento, are not logged.
- Every exception from `placeOrder()` is logged, card declines and other errors alike. An out-of-stock item or a missing address shows up too. The error column tells you which is which.
- Most modern gateways tokenize the card in the browser and never send the BIN or last 4 to Magento before the charge. For those, the card columns stay empty.
- If your store sits behind a proxy or CDN that Magento is not set up to trust, or a headless front end places orders from one server, every row shows that one IP address. Configure the real client IP header first. When you set the client IP header, also pass the exact IP addresses of your proxies as `trustedProxies` to `Magento\Framework\HTTP\PhpEnvironment\RemoteAddress` (ranges are not supported). With only `alternativeHeaders` set, Magento uses the first address in `X-Forwarded-For`, which any visitor can fake, so the IP address in a row can be false. Block direct access to the web server too, or a visitor can skip the proxy and send the header themselves.
- Nothing is sent to any outside server. The alert goes only to the addresses you set.

## Settings

Stores > Configuration > M-Connect Media > Failed Payment Log. All settings are global (default scope).

| Setting | Config path | Default |
|---|---|---|
| Logging: Enabled | `mconnect_failed_payment_log/general/enabled` | `1` |
| Mask Customer Email | `mconnect_failed_payment_log/general/mask_email` | `1` |
| Spike Alert: Enabled | `mconnect_failed_payment_log/alert/enabled` | `1` |
| Failures Threshold | `mconnect_failed_payment_log/alert/threshold` | `10` |
| Time Window (Minutes) | `mconnect_failed_payment_log/alert/window_minutes` | `15` |
| Minimum Minutes Between Alerts | `mconnect_failed_payment_log/alert/cooldown_minutes` | `60` |
| Send Alerts To (comma separated) | `mconnect_failed_payment_log/alert/recipients` | empty, uses the General Contact email (`trans_email/ident_general/email`) |
| Email Sender | `mconnect_failed_payment_log/alert/sender` | `general` |
| Keep Log For (Days) | `mconnect_failed_payment_log/log/retention_days` | `30` |

With logging set to No, nothing is recorded and no alert is sent. The purge cron still deletes old rows. The email template is "Failed Payment Log: Spike Alert" (Marketing > Email Templates > Add New Template > Load Template).

The admin page and the settings each have their own role resource (Sales > Operations > Failed Payments, and Stores > Configuration > M-Connect Failed Payment Log), so you choose which admin users see customer emails and IP addresses.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9 |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_Quote`, `Magento_Sales`, `Magento_Payment`, `Magento_Backend`, `Magento_Email`, `Magento_Config`, `Magento_Store` |

Magento cron must run for the spike alert and the purge. Magento must be able to send email for the alert.

## Install with Composer

```bash
composer config repositories.magento2-failed-payment-log vcs https://github.com/mcsventures/magento2-failed-payment-log
composer require mconnect/module-failed-payment-log:^1.0
bin/magento module:enable Mconnect_FailedPaymentLog
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/FailedPaymentLog`, then run the same `bin/magento` commands as above.

## Check that it works

1. Confirm the module and its table:

```bash
bin/magento module:status Mconnect_FailedPaymentLog
mysql -e "SHOW CREATE TABLE mconnect_failed_payment_log\G" your_database
```

2. Make one order attempt fail on purpose on a test store. A simple way: set a minimum order total on Check / Money Order that your cart cannot reach, then place the order through REST with that method.

```bash
bin/magento config:set payment/checkmo/min_order_total 100000
bin/magento cache:flush config
# create a guest cart, add a product, set the shipping address and method, then:
curl -X PUT "https://your-store.test/rest/V1/guest-carts/<masked_cart_id>/order" \
  -H "Content-Type: application/json" \
  -d '{"paymentMethod":{"method":"checkmo"}}'
```

The response is the normal Magento error "The requested Payment Method is not available." Remove the setting afterwards with `bin/magento config:delete payment/checkmo/min_order_total`.

3. Open **Sales > Operations > Failed Payments**, or query the table:

```bash
mysql -e "SELECT created_at, ip, customer_email, quote_id, payment_method, amount, error_message FROM mconnect_failed_payment_log ORDER BY entity_id DESC LIMIT 10" your_database
```

4. To test the alert, set the threshold to 1, make one more attempt fail, and wait for the next cron run (the job runs every 5 minutes). You can see the job in the cron table:

```bash
bin/magento config:set mconnect_failed_payment_log/alert/threshold 1
bin/magento cache:flush config
mysql -e "SELECT status, scheduled_at, executed_at, messages FROM cron_schedule WHERE job_code = 'mconnect_failed_payment_log_spike' ORDER BY schedule_id DESC LIMIT 5" your_database
```

Times in the table are UTC. The admin page and the email show your store time zone. Sent alerts and errors are logged in `var/log/failed_payment_log.log`.

## Uninstall

```bash
bin/magento module:disable Mconnect_FailedPaymentLog
composer remove mconnect/module-failed-payment-log
bin/magento setup:upgrade
bin/magento cache:flush
```

If the `mconnect_failed_payment_log` table is still there afterwards, drop it with `DROP TABLE mconnect_failed_payment_log;` and remove the flag with `DELETE FROM flag WHERE flag_code = 'mconnect_failed_payment_log_last_alert';`.

## Need help with your store?

This module is free under the MIT license and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-failed-payment-log/issues).

M-Connect Media builds and maintains Magento 2 stores and extensions. If your store is under a card-testing attack now, or you want someone to check the checkout, the payment setup and the rest of the store, see our [Magento security audit](https://www.mconnectmedia.com/magento-security-audit), [Magento support services](https://www.mconnectmedia.com/magento-support-services) or [contact us](https://www.mconnectmedia.com/contact).

Need the failures sent to Slack, or a block rule for one gateway? Our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can build it.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Spam Registration Blocker: [GitHub](https://github.com/mcsventures/magento2-spam-registration-blocker), [product page](https://www.mconnectmedia.com/magento-2-spam-registration-blocker.html)
- Admin Login Alert: [GitHub](https://github.com/mcsventures/magento2-admin-login-alert), [product page](https://www.mconnectmedia.com/magento-2-admin-login-alert.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)
- API Token Audit: [GitHub](https://github.com/mcsventures/magento2-api-token-audit), [product page](https://www.mconnectmedia.com/magento-2-api-token-audit.html)
- CSP Report Collector: [GitHub](https://github.com/mcsventures/magento2-csp-report-collector), [product page](https://www.mconnectmedia.com/magento-2-csp-report-collector.html)

- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel) | [Product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)

- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log) | [Product page](https://www.mconnectmedia.com/magento-2-email-log.html)

- CMS Revision History: [GitHub](https://github.com/mcsventures/magento2-cms-revision-history) | [Product page](https://www.mconnectmedia.com/magento-2-cms-revision-history.html)

- Low Stock Digest: [GitHub](https://github.com/mcsventures/magento2-low-stock-digest) | [Product page](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)

- Guest Cart Guard: [GitHub](https://github.com/mcsventures/magento2-guest-cart-guard) | [Product page](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

- Category Mass Assign: [GitHub](https://github.com/mcsventures/magento2-category-mass-assign) | [Product page](https://www.mconnectmedia.com/magento-2-category-mass-assign.html)

- Order Fraud Hold: [GitHub](https://github.com/mcsventures/magento2-order-fraud-hold) | [Product page](https://www.mconnectmedia.com/magento-2-order-fraud-hold.html)

- Guest Coupon Limit: [GitHub](https://github.com/mcsventures/magento2-guest-coupon-limit) | [Product page](https://www.mconnectmedia.com/magento-2-guest-coupon-limit.html)

- Order Comment Author: [GitHub](https://github.com/mcsventures/magento2-order-comment-author) | [Product page](https://www.mconnectmedia.com/magento-2-order-comment-author.html)

- Group Minimum Order: [GitHub](https://github.com/mcsventures/magento2-group-minimum-order) | [Product page](https://www.mconnectmedia.com/magento-2-group-minimum-order.html)

- Salable Qty Fixer: [GitHub](https://github.com/mcsventures/magento2-salable-qty-fixer) | [Product page](https://www.mconnectmedia.com/magento-2-salable-qty-fixer.html)

- Promo Mass Actions: [GitHub](https://github.com/mcsventures/magento2-promo-mass-actions) | [Product page](https://www.mconnectmedia.com/magento-2-promo-mass-actions.html)

All our Magento 2 extensions: [https://www.mconnectmedia.com/magento-2-extensions.html](https://www.mconnectmedia.com/magento-2-extensions.html)

## License

MIT. See [LICENSE](LICENSE).
