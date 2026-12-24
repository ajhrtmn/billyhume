# Changelog — BH Monetization (WooCommerce)

Newest first. Recent releases have their own line; older ones are summarized. The full detail of each change is in git.

0.10.5 - A checkout that was started but never paid now closes quietly. WooCommerce cancels those after an hour, and the site told the buyer their order "was refunded or cancelled", counted it as a refund on their record, and could take back store credit they already had. Refunds wrongly counted that way are removed once, automatically. Real refunds work as before. 4 new tests.

0.10.4 - The gift box's styles also load on the Sales Page.

0.10.3 - A course's store product is named just the course ("Low End Theory"), without "(Course)", so the cart, checkout and receipts show the plain name. Takes effect the next time the course is saved, or rename the product under Products.
0.10.2 - The "Add coupons" link on the checkout and cart pages is green, bigger and outlined so buyers can find where to type a code.
0.10.1 - The red "test mode on the live site" warning (and its test) now also recognizes WooCommerce PayPal Payments, the PayPal plugin this site will use. PAYMENTS-SETUP.md rewritten for that plugin. 1 new test.

0.10.0 - Checkout looks right on phone and desktop: proper side padding and spacing (it touched the screen edges), field labels you can read on a dark site, and Place Order is a real full-width button (color and text color adjustable in the Design Suite under "Checkout page"). A course-only order asks only for name, email and country, no street address. 1 new test.

0.9.0 - Payment safety, from a security pass with PayPal and Stripe (Bluehost Payments & Shipping) installed. A disputed or reversed payment (chargeback) pauses the buyer's access; winning the dispute gives it back, losing removes it. A paid order with nothing to ship completes at once, so a course bought with a tip or tier opens right away. Refreshing a page that adds a course already in the cart no longer leaves an error that blocks Place Order. wp-admin shows a red warning, and a test fails, if a payment method is in test mode on the live site. 4 new tests.

0.8.3 - Gift purchases land on the plain cart address, so refreshing the cart no longer adds a second gift or keeps the friend's email in the address bar.

0.8.2 - Code tidy: type notes in gifts, referrals and the checkout opt-in (no change in behavior).

0.8.1 - Checkout shows an empty "Send me news" box only when the billing country is in the EU/EEA/UK, and saves the answer on the buyer's account (new or existing; an unticked box never undoes an earlier yes).

0.8.0 - Courses can be bought as a gift: a "Buy it as a gift" box under the course's Buy button sends the recipient a claim link; they claim it on their own account (a "Claim your gift" page now sets itself up). A refunded gift order cancels an unclaimed code; someone who already owns the course can't use up a gift of it. Referral rewards are now an emailed single-use coupon (10% of what the friend paid, for that referrer only, 12 months), cancelled if the order is refunded; using your own code is refused at checkout; a repeat "order completed" can no longer reward twice. The wallet is hidden (data kept; `bhm_show_wallet` filter shows it again) and the account tab is now "Refer a Friend".

0.7.3 - The tiers page link falls back to the home page unless the page is published (drafts and private pages were linked). The monthly equivalent of an annual price is rounded, not truncated.

0.7.2 - Wording is now a BH_Props provider: changes made with `wp bh set` (or the future admin screen) apply on top of words.php.

0.7.1 - Admin-screen wording (settings, tiers, gift access, storefront) moved into `words.php`; output unchanged. PHPStan fixes, shorter comments and a condensed changelog.

0.7.0 - Rescoped to selling courses and supporter tiers: removed streaming-only track pricing, pay-per-play gating, auctions, the anchored purchase ledger and track downloads (course video downloads stay). The buy-button block lists courses. Customer-facing wording moved into `words.php` (`BHM_Words`). Wallet, referrals and storefront remain but are unused.

0.6.13 - Members who log in, or land on WooCommerce's My account page, go to the site's account page instead.
0.6.12 - Fix: a guest could pay and get nothing. Checkout now requires an account for anything that grants access, and a guest purchase is attached to (or creates) an account.
0.6.11 - "Gift access" box on anything sold once: a real $0 completed order, so access works exactly like a sale.
0.6.10 - Order-received page links a buyer straight to what they bought.
0.6.8 - Security: two simultaneous gift redemptions could both succeed; now a single conditional update.
0.6.6–0.6.7 - Supporter tier card and button styles are editable in the Design Suite.
0.6.3–0.6.5 - The supporter tiers page creates itself and explains itself when no tiers exist yet.
0.6.1 - Money paths keep working when one order-completion step fails.

## Earlier history, in brief

- 0.5.x: one-time course purchase support; downloadable lesson videos with a download limit; tier-gating for ordinary posts and pages; first real-database integration test; PHPStan level 6 clean with real WooCommerce stubs.
- 0.4.x: annual pricing, free trials, per-tier benefit lists and cover images; gift memberships; pay-what-you-want; pause/resume subscription; blocks for the buy button, tip jar and tiers; fraud flags for refund abuse and top-up velocity; CRM and Metrics widgets.
- 0.1–0.3: supporter tiers on WooCommerce products, entitlements as the single source of access, the tip jar and wallet.
