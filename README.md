# RealHomes Memberships Add-ons

A companion plugin for **RealHomes Memberships** (Inspiry Memberships) that lets you sell
optional paid add-on services alongside your membership packages. Buyers pick add-ons at
checkout and pay for the membership plus the chosen add-ons in **one combined Stripe
payment**.

The plugin makes **no edits** to RealHomes Memberships. It hooks into the actions that
plugin already exposes and reuses its Stripe success handler, so it stays upgrade-safe.

## Features

- An **Add-ons** library (custom post type): each add-on has a title, a list of "what's
  included" bullet points, and a price you can change at any time.
- A picker on every membership package to choose which add-ons it offers.
- Add-on checkboxes with a live running total on the membership checkout.
- A single combined Stripe Checkout payment for the membership and the selected add-ons.
- Purchased add-ons recorded on the user (`rh_active_addons`) and on the receipt
  (`ims_receipt_addons`), plus a dashboard panel that lists them.
- Price-change history logged on each add-on.

## Billing behaviour

Add-on billing follows the membership:

- **One-time package** (no Stripe Price ID): add-ons are a one-time charge in the same
  `mode=payment` Checkout Session.
- **Recurring package** (has a Stripe Price ID) bought with "Recurring Payments?" ticked:
  add-ons recur on the **same interval** as the membership (`mode=subscription`), so the
  base and add-ons renew together. The interval is read from the package's Stripe Price,
  falling back to its billing period. Stripe requires every recurring line item to share
  one interval, so the package's Stripe Price interval must match its billing period.

## What an add-on grants

Intentionally left to the theme. Read the `rh_active_addons` user meta (an array of
`{id, label, price, purchased_at, receipt_id}`) and act on it however you like, for example
feature the seller's listing, enable a video tour, and so on.

## Requirements

- WordPress 6.0+
- PHP 7.2+
- The **RealHomes Memberships** (Inspiry Memberships) plugin, active. This plugin
  self-deactivates if it is not.
- Stripe configured in RealHomes Memberships. v1 is Stripe-only; the add-on picker is
  hidden for PayPal / bank-transfer buyers.

## How it works

The plugin builds its own Stripe Checkout Session (base + add-on line items), writes the
session id to the `realhomes_stripe_session_id` post meta on the membership, and redirects
to RealHomes Memberships' standard success URL. The host plugin's existing
`membership_payment_completed()` handler then grants the membership, generates the receipt,
schedules expiry, and emails the user and admin. The add-on selection is carried across the
redirect in a transient and recorded on the `ims_stripe_simple_payment_success` action.

## Installation

1. Copy the `realhomes-membership-addons` folder into `wp-content/plugins/`.
2. Activate it from **Plugins** (RealHomes Memberships must already be active).
3. Create add-ons under **Memberships → Add-ons**, then attach them to a package on its
   edit screen.

## License

GPLv2 or later.
