# Taking payments: setting up PayPal

A step-by-step guide for Billy. It takes about 20 minutes. Do it on the **live site** (billyhume.net) in wp-admin, never on the copy on your computer.

The plugin is **WooCommerce PayPal Payments** (free, made by WooCommerce). Bluehost's **Payments & Shipping** plugin stays **off**: with both on, buyers could see two PayPal buttons.

## What you'll have at the end

- A **PayPal** button at checkout. Buyers can pay from their PayPal balance or with a card.
- Money lands in **your PayPal business account**. Move it to your bank from PayPal.
- When someone pays, their order completes and the course opens **right away**, with nothing for you to approve.

## Where things stand (December 21, 2026)

Already done on billyhume.net: the site update (step 1), the PayPal plugin installed and turned on (step 2), and the course price set to $99 (step 4). Payments & Shipping is off. **Billy starts at step 3.**

What we need from Billy:

- [ ] His **PayPal Business** login, used by him in step 3 (nobody else should type it).
- [ ] A **second PayPal account** (a personal one, or a friend's) for the real test purchase in step 6.
- [ ] Which email address buyers' receipts come **from**. It's currently `hello@codegreer.com`; `support@billyhume.net` would match the rest of the site. Change it in **WooCommerce → Settings → Emails**.
- [ ] His business address for **WooCommerce → Settings → General**. It's blank, with the state set to California.
- [ ] The day to open the store (step 5). Until then visitors can't see checkout.

## Before you start

- [ ] Sarah, AJ and you have agreed on the day.
- [ ] You can log in to wp-admin on billyhume.net as an administrator.
- [ ] You have a **PayPal Business** account, its email address is confirmed, and your bank is linked.
- [ ] There's a fresh backup of the live site.

## Step 1: Get the latest site update

1. wp-admin → **Site Tools → Debug Tools → GitHub Updates**.
2. Click **Check now**, then **Update now**.
3. Clear the page cache: **Settings → WP Super Cache → Delete Cache**.

## Step 2: Install the PayPal plugin

1. Go to **Plugins**. If **Payments & Shipping** is active, check with Sarah or AJ, then click **Deactivate**. Don't delete it.
2. Go to **Plugins → Add New** and search for **WooCommerce PayPal Payments**. Other plugins have similar names, so check the name exactly.
3. Click **Install Now**, then **Activate**.

## Step 3: Connect PayPal

Open the plugin's setup page (there's a link to it after you activate). The wording can change a little between versions.

1. Click **Activate PayPal Payments**. Leave **Sandbox Mode** (under *See advanced options*) **off**. Sandbox is PayPal's practice mode: nobody is really charged, and a pretend payment would still open the course.
2. Choose **Business**.
3. For what you sell, choose **Virtual**. Add **Physical Goods** when you start selling merch.
4. Choose the checkout options. PayPal and cards are enough to start.
5. Sign in with **your PayPal business account** and click **Connect to PayPal**. If no window opens, allow pop-ups for billyhume.net in your browser.

In the plugin's **Settings** tab, leave **Authorize Only** off. With it on, PayPal only reserves the money, and the course doesn't open until you collect it by hand.

## Step 4: Set the course price

**Courses → your course**, or **Customize → Sales Page**. It's the same price in both places. **A course with no price is free to anyone with an account.**

## Step 5: Open the store

WooCommerce may be in "Coming soon" mode, which hides the cart and checkout from everyone but you.

1. **WooCommerce → Settings → Site visibility**.
2. Choose **Live** and click **Save changes**.
3. Clear the page cache again (**Settings → WP Super Cache → Delete Cache**).

## Step 6: Check it works

1. **Site Tools → Debug Tools → Run all tests**. Everything should pass. If *"no payment method is in test mode on the live site"* fails, PayPal is connected to a sandbox account: go back to step 3.
2. Open the Sales Page in a **private/incognito window**, click **Buy Now**, and check that checkout shows the PayPal button and the right price.
3. Buy the course with a **different** PayPal account (PayPal won't let your business account pay itself). Check that the order says **Completed** and the course opens.
4. Refund it (see below) and check that the course closes again. PayPal may keep part of its fee.

Do steps 3 and 4 before you announce anything.

## What happens on its own

| When… | The site… |
|---|---|
| Someone pays | Completes the order and opens the course. |
| You refund the **full** amount | Removes their access to the course. |
| You refund **part** of it | Lets them keep the course. |
| A buyer opens a dispute with PayPal | **Nothing yet.** PayPal emails you, and they keep access until it's settled. |
| PayPal takes the money back (you lose a dispute) | Cancels the order and removes their access. |
| An order includes something to ship | Waits for you to mark it **Completed** after you've sent it. |

## Refunding someone

1. **WooCommerce → Orders**, then open the order.
2. Click **Refund** (under the items), type the amount, then click the refund button that says **via** PayPal.

Don't use *Refund manually*. It only records the refund on the site, and you'd have to send the money yourself in PayPal.

## If someone opens a dispute

Answer it on paypal.com. To pause their access while you wait, open the order and change its status to **On hold**. If you win, change it back to **Completed** and the course opens again.

## If something's wrong

| Problem | Fix |
|---|---|
| No PayPal button at checkout | Check in the plugin's settings that your account is connected and PayPal is turned on under **Payment Methods**. Then purge the cache. |
| Visitors see "Great things are on the horizon" | The store is still in "Coming soon" mode. Do step 5. |
| A red box in wp-admin says *"Payments are in test mode on the live site"* | PayPal is connected to a sandbox account. Disconnect it in the plugin's settings and connect your real one. |
| Two PayPal buttons at checkout | Payments & Shipping is on as well. Deactivate it. |
| PayPal says the account "can't receive payments" | Log in at paypal.com and clear any notice there (confirm email, add a bank, verify identity). |
| Someone paid but can't see the course | Open the order. If it says *Processing* or *On hold*, check PayPal's note on the order. |

PayPal's own guide: https://woocommerce.com/document/woocommerce-paypal-payments/paypal-payments-startup-guide/

When in doubt, change nothing else and ask.
