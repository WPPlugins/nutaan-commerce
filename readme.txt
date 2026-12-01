=== Nutaan-Commerce ===
Contributors: nutaancommerce, anushkakumari
Tags: woocommerce, integration, customer support
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Nutaan Commerce to WooCommerce without copying API keys.

== Description ==

This development connector opens the Nutaan sign-in or email-verification flow, directs the merchant to WooCommerce approval, verifies the resulting connection and provides dashboard and disconnect controls. New customers approve a separate recurring Nutaan Commerce subscription through Razorpay after connection. Growth costs USD 500/month and Enterprise USD 1,200/month; each includes up to two WooCommerce stores. Available billing cycles are disclosed before approval. Existing Nutaan arrangements remain unchanged. Checkout requires server configuration and is disabled by default in this development release.

After verified connection and applicable paid access, it can enable the storefront assistant and hand a confirmed bag to the native WooCommerce cart. Background catalogue/order sync runs on Nutaan. Saved-checkout capture and recovery are off by default and require separate merchant setup and shopper opt-in. COD contact also requires explicit consent. Returns require merchant approval; automatic refunds require a compatible gateway and WooCommerce 11.1 or later. Enterprise calling and WhatsApp require separate configured workflows and applicable usage charges. Core connection, sync and widget flows have been exercised on isolated HTTPS test stores. Payment-gateway and permanent-host validation are still required before public release.

== External service ==

The plugin contacts https://nutaan.com when an administrator starts/checks a connection or disconnects. It sends the store URL, random plugin instance and temporary challenge or a limited status/disconnect token. After separate merchant approval, WooCommerce sends REST keys directly to Nutaan over HTTPS. The plugin never renders those keys in browser markup. Nutaan uses authorised access for the connected service.

Service: https://nutaan.com/nutaan-commerce
Terms: https://nutaan.com/terms
Privacy: https://nutaan.com/privacy
Support: https://calendly.com/wbavishek/demo

Activation alone does not contact shoppers or change subscriptions. After connection, the enabled storefront assistant requests public configuration from Nutaan and loads the Nutaan widget. Shopper conversations are processed by the connected Nutaan service. Pause the assistant in WooCommerce > Nutaan Commerce.

== Recovery, COD and returns ==

Saved-checkout capture is optional and off by default. Enable it in WooCommerce > Nutaan Commerce. Shoppers explicitly save their native cart with email and optional international phone number, choosing email, WhatsApp and/or AI calling separately. No permission is preselected. Unsubmitted checkout fields are not collected. Saved checkout data and opaque recovery links expire after seven days. Recovery sync uses WordPress cron for retries; configure working cron on your host. WordPress transients expire on read and are cleaned by scheduled maintenance, rather than at an exact wall-clock instant.

Nutaan receives the opted-in name/email/phone, selected channels, consent reference, product titles/quantities, cart total/currency, timestamps and recovery link. It stores a seven-day saved-checkout record, with a durable minimal contact ledger for duplicate prevention. Enable a recovery workflow separately on Nutaan. At most one attempt per selected channel is made, with quiet periods between channels. Calls require a configured dedicated recovery agent and eligible plan, and are the final step. Sending requires configured email/WhatsApp service and appropriate approved templates. Purchases, opt-outs and uncertain delivery outcomes suppress further automatic contact. Optional one-use coupons are native WooCommerce coupons restricted to the saved email. No shopper payments are collected by this plugin.

The separate COD opt-in is unchecked by default. Nutaan rechecks the live COD order and consent before contact. Verification writes metadata and approved address corrections; it does not automatically cancel, fulfil, refund or collect payment.

Returns require merchant approval and parcel receipt. A fresh WooCommerce refund preview determines the selected-item amount, including native tax calculations. Confirming a refund uses the store's supported gateway. Shipping charges and stock are not automatically refunded/restocked. Unknown outcomes are reconciled by reading; the financial request is never automatically repeated. Unsupported gateways require a merchant-managed refund in WooCommerce with the Nutaan RMA reference; the merchant must explicitly confirm that funds were settled. Exchanges verify an existing merchant-created replacement order with matching customer/items; Nutaan does not create or charge replacement orders.

These are development capabilities. New-account verification and separately configured Woo billing are included; actual payment-gateway verification remains pending. This release does not migrate existing subscriptions. Existing customer subscription arrangements are unchanged.

== Installation ==

1. Install and activate WooCommerce.
2. Upload and activate the Nutaan Commerce plugin ZIP.
3. Open WooCommerce > Nutaan Commerce > Connect to Nutaan.
4. Sign in with your existing account, or create an account and verify your email. Approve access on your WooCommerce store.
5. Return to the plugin and choose Check connection.
6. New customers open the dashboard connection page to approve their plan. Existing customers keep their original arrangement.

Public HTTPS stores at the domain root are supported. Subdirectory stores need additional setup. Local Playground is a fixture, not proof of production callback compatibility.

== Frequently Asked Questions ==

= Does activation change my subscription? =
No. Existing subscription arrangements remain unchanged.

= Does a success URL mean the store is connected? =
No. A saved temporary challenge and then a limited token verify the status with Nutaan.

= How do I revoke access? =
Use Disconnect, or revoke the Nutaan key under WooCommerce > Settings > Advanced > REST API. Uninstall removes local settings but does not cancel subscriptions or delete customer records. Disconnect before uninstalling to remove the remote connection.

== Changelog ==

= 0.4.0 =
* Account verification, scoped returning sessions and separate recurring WooCommerce plans.
* Server-verified paid-cycle access, one-use password setup and a maximum of two stores per plan.
* Existing subscription arrangements remain unchanged.

= 0.3.0 =
* Optional explicit-consent checkout capture, expiring restore/stop links and coordinated recovery workflow.
* Live COD checks and metadata/address write-back without automatic order-status changes.
* Merchant-reviewed native refund previews, safe reconciliation and verification of existing replacement orders.

= 0.2.0 =
* Full paginated background catalogue/order sync and visible retry status on Nutaan.
* Optional automatic storefront assistant and signed, shopper-confirmed multi-item cart handoff.

= 0.1.0 =
* Initial development connector with administrator/nonces checks, HTTPS approval and verified connection controls.
