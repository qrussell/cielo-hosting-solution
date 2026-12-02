# Changelog

## 2.0.0

Cielo Hosting Solution is now an add-on for SkyHS Hosting Solution instead of a fork of it. It needs SkyHS 1.0.8 or later with the Cielo hook patches (the `skyhs-upstream` branch, released as `skyhs-<version>-cielo.<n>`).

- Client dashboard: free subdomain setup, WordPress install (WP Toolkit or Installatron), one-click WordPress login, domain change, password reset and optional SSH access on each hosting record.
- External cPanel accounts: clients can link cPanel accounts hosted elsewhere and list and log in to their WordPress sites.
- Admin "WordPress Fleet" page: WordPress installs on every WHM server, matched to hosting records and subscriptions. An optional "Billed WP Sites" tab (on by default, switch in Cielo settings) shows SkyHS's WordPress Sites manager for adding, suspending and deleting billed site records.
- PayPal strict cart: hosting plans are checked out on their own.
- New account defaults: contact email set to the owner, optional username prefix.
- Settings live on a "Cielo" tab in SkyHS settings.
- WordPress sites model setting: "Included with hosting" (clients add sites to their hosting accounts, no per-site billing), "Billed per site" (SkyHS site plans only), "Both", or "Custom". Each client dashboard panel and each Fleet tab can also be switched on or off on its own, and an optional limit caps sites per hosting account.
- Client "All WordPress Sites" tab listing every site across the client's hosting accounts, external cPanel accounts and billed site plans (needs SkyHS hooks version 2).

Security:
- Every AJAX action checks a nonce and that the user owns (or was invited to) the record.
- Client-side account termination is removed; cancellations go through SkyHS.
- cPanel passwords are no longer stored in plain text. External cPanel tokens are encrypted with SkyHS's key.
- Direct cPanel requests refuse private and local addresses.

Removed: the "Website Hosting" product type and everything SkyHS itself already provides.
