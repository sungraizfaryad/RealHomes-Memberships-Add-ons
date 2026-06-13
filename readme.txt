=== RealHomes Memberships Add-ons ===
Contributors: sungraizfaryad
Tags: memberships, stripe, add-ons, realhomes, inspiry
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.2
Stable tag: 1.0.0
License: GPLv2 or later

Sell optional paid add-on services alongside RealHomes (Inspiry) membership packages.
Buyers pick add-ons at checkout and pay for the membership plus the chosen add-ons in
one combined Stripe payment.

== Description ==

A companion plugin for RealHomes Memberships (Inspiry Memberships). It does not modify
that plugin. It adds:

* An **Add-ons** library (custom post type) where each add-on has a title, a list of
  "what's included" bullet points, and a price you can change at any time.
* A picker on each membership package to choose which add-ons it offers.
* Add-on checkboxes with a live running total on the membership checkout.
* A single combined Stripe Checkout payment for the membership and the selected add-ons.
* A record of purchased add-ons on the user (`rh_active_addons`) and on the receipt
  (`ims_receipt_addons`), plus a dashboard panel listing them.

What an add-on actually grants is left to the theme: read `rh_active_addons` (an array
of {id, label, price, purchased_at, receipt_id}) and act on it however you like.

= Billing behaviour =

Add-on billing follows the membership:

* **One-time package** (no Stripe Price ID): add-ons are a one-time charge in the same
  `mode=payment` Checkout Session.
* **Recurring package** (has a Stripe Price ID) bought with the "Recurring Payments?"
  option ticked: add-ons recur on the same interval as the membership
  (`mode=subscription`), so the base and add-ons renew together. The interval comes from
  the package's Stripe Price (falling back to the package's billing period). Stripe
  requires every recurring line item to share one interval, so the package's Stripe Price
  interval must match its billing period.

= Scope (v1) =

* Stripe only. Add-on selection is hidden for PayPal / bank-transfer buyers.
* Requires the RealHomes Memberships plugin to be active (self-deactivates otherwise).

== How it works (technical) ==

The plugin builds its own Stripe Checkout Session (base + add-on line items), writes the
session id to the `realhomes_stripe_session_id` post meta on the membership, and redirects
to RealHomes Memberships' standard success URL. The host plugin's existing
`membership_payment_completed()` handler then grants the membership, generates the receipt,
schedules expiry, and emails the user and admin, for both one-time and subscription
sessions. The add-on selection is carried across the redirect in a transient and recorded
on the `ims_stripe_simple_payment_success` action.

== Changelog ==

= 1.0.0 =
* Initial release.
