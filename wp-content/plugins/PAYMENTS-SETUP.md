# Taking payments: setting up PayPal

A step-by-step guide for Billy. It takes about 20 minutes. Do it on the **live site** (billyhume.net) in wp-admin.

Card payments through Stripe are not set up yet. This guide covers PayPal only.

## What you'll have at the end

- A yellow **PayPal** button at checkout. Buyers can pay from their PayPal balance, or with a card through PayPal, without an account.
- Money lands in **your PayPal business account**. Move it to your bank from PayPal.
- When someone pays, their order completes and the course opens **right away**, with nothing for you to approve.

## Before you start

- [ ] You can log in to wp-admin on billyhume.net as an administrator.
- [ ] You have a **PayPal Business** account. A personal account works too: PayPal offers to upgrade it for free during step 2.
- [ ] Your PayPal email address is confirmed. PayPal refuses to connect an account with an unconfirmed email.

## Step 1: Get the latest site update

1. wp-admin → **Site Tools → Debug Tools → GitHub Updates**.
2. Click **Check now**, then **Update now**.
3. Purge the page cache: in the black bar at the top, **Caching → Purge All**.

## Step 2: Connect PayPal

1. In the left menu, click **Payments**. You'll see a list of payment providers.
2. Next to **PayPal** (marked *Active*), click **Manage**.
3. Under **Environment**, choose **Live**. Never choose *Sandbox* on the real site: in Sandbox mode nobody is really charged, and anyone could fake a payment to unlock a course.
4. Click **Save Options**.
5. Click **Connect with PayPal**. A PayPal window opens. If nothing appears, allow pop-ups for billyhume.net in your browser.
6. Sign in with **your PayPal business account** and agree to connect it. The window closes on its own.
7. The page should now say **Onboarding status: Active**.

### Settings on the same page

| Setting | Choose | Why |
|---|---|---|
| **Enable PayPal Payments** | On | Shows PayPal at checkout. |
| **Payment action** | **Sale** | Takes the money straight away so the course opens. *Authorize and capture* puts every order on hold until you finish it by hand. |
| **Invoice prefix** | `BH-` (optional) | Only matters if this PayPal account also sells somewhere else. It keeps the order numbers apart. |

On the **Payment methods** tab, keep **card** ticked so buyers without a PayPal account can pay by card. The other buttons (Venmo, Pay Later) appear only for buyers PayPal decides are eligible, so it's safe to tick them.

### Ignore these

The Payments list also offers **Accept payments with Woo** and **PayPal Payments (Official)** with **Install** buttons. Don't install them. PayPal already works through the *Bluehost Payments & Shipping* plugin, and a second PayPal plugin would show two PayPal buttons and confuse orders. Don't deactivate or delete *Payments & Shipping* either.

## Step 3: Open the store

WooCommerce may be in "Coming soon" mode, which hides the shop from everyone but you.

1. **WooCommerce → Settings → Site visibility**.
2. Choose **Live** and click **Save changes**.
3. Purge the page cache again (**Caching → Purge All**).

## Step 4: Check it works

1. **Site Tools → Debug Tools → Run all tests**. Everything should pass. If a test says *"no payment method is in test mode on the live site"* failed, PayPal is still on Sandbox: go back to step 2.
2. Open the course's Sales Page in a **private/incognito window**, click **Buy**, and check that checkout shows the yellow PayPal button and the right price.
3. Optional real test: buy the course yourself with a **different** PayPal account (PayPal won't let your business account pay itself), then refund it (see below). PayPal may keep part of its fee on a refund.

## What happens on its own

| When… | The site… |
|---|---|
| Someone pays | Completes the order, opens the course, and emails both of you a receipt. |
| You refund the **full** amount | Removes their access to the course. |
| You refund **part** of it | Lets them keep the course. |
| A buyer opens a dispute or chargeback with PayPal | Pauses their access and puts the order **On hold**. You win: access comes back. You lose: it's removed. |
| An order includes something to ship | Waits for you to mark it **Completed** after you've sent it. |

## Refunding someone

1. **WooCommerce → Orders**, then open the order.
2. Click **Refund** (under the items), type the amount, then click **Refund $… via Pay with PayPal**.

Use the **via PayPal** button, not *Refund manually*. The via-PayPal button sends the money back automatically. *Refund manually* only records the refund on the site, and you'd have to send the money yourself in PayPal.

## If something's wrong

| Problem | Fix |
|---|---|
| No PayPal button at checkout | Payments → PayPal → Manage. **Onboarding status** must say *Active* and **Enable PayPal Payments** must be on. Then purge the cache. |
| A red box in wp-admin says *"Payments are in test mode on the live site"* | PayPal is on Sandbox. Switch **Environment** to **Live**, save, and reconnect with your real account. |
| PayPal says the account "can't receive payments" | Log in at paypal.com and clear any notice there (confirm email, add a bank, verify identity). |
| Someone paid but can't see the course | Open the order. If it says *Processing* or *On hold*, check PayPal's note on the order. A *Completed* order always opens the course. |
| The Connect window says something about pop-ups | Allow pop-ups for billyhume.net in your browser and click **Connect with PayPal** again. |

When in doubt, change nothing else and ask.
