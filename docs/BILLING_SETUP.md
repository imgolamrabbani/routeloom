# RouteLoom — Polar.sh Billing & License Key Setup ($0/mo MoR)

RouteLoom reuses the live **$0/month Polar.sh** organization **`bani`** (`c9b3a57f-c07f-4f81-b9b8-aa9f5b497a1e`) and Polar's public Customer Portal License Keys API via `wp_remote_post()`. **Zero secret API keys are shipped in the WordPress plugin.**

---

## Step 1: Create the RouteLoom License Key Benefit
1. Open [polar.sh/dashboard/bani](https://polar.sh/dashboard/bani) → **Products → Benefits → + New Benefit**.
2. Select **License Keys** and configure:
   - **Description:** `RouteLoom Pro License (Up to 3 WordPress sites)`
   - **Prefix:** `ROUTELOOM`
   - **Activation Limit:** `3` (allows use across staging + production sites; seats can be freed anytime from **Tools → RouteLoom → License**)
   - **Expiration:** `Never` (Polar automatically revokes keys on canceled monthly subscriptions)
3. Save the benefit.

---

## Step 2: Create RouteLoom Pro Products
Go to **Products → + New Product** in `bani` and create:

1. **RouteLoom Pro — Early Bird (Perpetual One-Time)**
   - **Pricing:** One-time purchase — **$24 USD** (Standard later: **$29 USD**)
   - **Benefits:** Attach `RouteLoom Pro License (Up to 3 WordPress sites)`
2. **RouteLoom Pro — Monthly (Optional)**
   - **Pricing:** Recurring Monthly — **$5 USD / month**
   - **Benefits:** Attach `RouteLoom Pro License (Up to 3 WordPress sites)`

---

## Step 3: Generate Checkout Links
1. Go to **Products → Checkout Links → + New Checkout Link**.
2. Generate links for:
   - **RouteLoom Pro — Early Bird ($24)** → set as `POLAR_CHECKOUT_URL_EARLY_BIRD` / `POLAR_CHECKOUT_URL_LIFETIME`
   - **RouteLoom Pro — Monthly ($5/mo)** → set as `POLAR_CHECKOUT_URL_MONTHLY`
3. Copy `.env.example` to `.env` inside `products/routeloom/` and paste the live `https://buy.polar.sh/...` URLs.
4. Wire the checkout URLs into `products/routeloom/plugin/routeloom.php` and `products/routeloom/website/index.html` before packaging `routeloom-1.0.0.zip`.

---

## Step 4: Verify Activation Flow
1. Issue a test key from **Products → Benefits → License Keys** in Polar Dashboard.
2. In WordPress Admin, open **Tools → RouteLoom → License**, paste the `ROUTELOOM-...` key, and click **Activate**.
3. Verify Regex Rules, Ring-Buffer 404 Monitor, `.htaccess`/Nginx Exporter, and Redirect-Chain Auditor unlock immediately, and clicking **Deactivate** frees the site slot.
