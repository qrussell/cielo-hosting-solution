# Changelog

## 2.0.8 (2026-12-09)

The plugin's author name now matches the website.

### Changes
- **Author name.** The Plugins screen and the View details window show the author as **Cielo Cloud Plugins** (two words, as on [cielocloud.org](https://cielocloud.org/)). The author link still goes to cielocloud.org and the plugin's home page link to [cielohs.cielocloud.org](https://cielohs.cielocloud.org/).

## 2.0.7 (2026-12-09)

Fix hosting plans whose cPanel account was never created, with one click.

### New
- **Create a plan's missing cPanel account.** Some plans set up by Cielo 1.x name a cPanel account and address that were never created on the server, so the WordPress tab shows "The cPanel account … does not exist". Admins now see a **Create the cPanel account** button under that message, in both the By plan and All sites views. It checks with WHM that the account really is missing, creates it on the plan's own address, emails the login to the plan owner and reloads the plan's sites. Clients never see the button.

### Changes
- **Plugin details.** The author is now **CieloCloud Plugins** with a link to [cielocloud.org](https://cielocloud.org/), and the plugin's home page link goes to the showcase site, [cielohs.cielocloud.org](https://cielohs.cielocloud.org/).
- **Tested up to WordPress 7.2.**

### Under the hood
- Release tags with a suffix (for example v2.1.0-beta.1) are published as GitHub pre-releases, so sites on a stable version are never offered a preview.

## 2.0.6 (2026-12-09)

A fuller plugin details page and an author link.

### Changes
- **View details explains the add-on.** The plugin's View details window now describes what Cielo does for clients and admins, how it works with SkyHS, requirements, installation steps and a short FAQ.
- **Author link.** "cielocloud plugins" on the Plugins screen links to the showcase site, cielohs.cielocloud.org.

## 2.0.5 (2026-12-07)

Plans whose cPanel account is missing on the server are fixed or explained.

### Fixes
- **Plans linked to a cPanel account that doesn't exist.** Cielo 1.x saved a username before the account was created, so some plans named an account the server never had ("Could not read the account domains", "Could not open cPanel"). Cielo now checks the account with WHM; when exactly one account owns the plan's domain, the plan is re-linked to it (the old name is kept and logged). Otherwise the error names the missing account.
- **Reading an account's domains** falls back to WHM's own domain list when the cPanel account won't answer, and the admin scan details show the server's raw answers.

## 2.0.4 (2026-12-05)

WordPress sites found reliably on each plan, a clearer install form, and automatic setup of new hosting on a random address.

### Fixes
- **WordPress sites on plans are found again.** Sites added from a plan (and those moved from 1.x) always show for it. The scan no longer mistakes a server error for "no WordPress": it reads every answer format WHM uses, adds addon and subdomains when the server lists only the main domain, and always checks wp/, blog/ and wordpress/.
- **Scan details for admins.** Under each plan's site list, admins see what the scan checked and any server error.
- **Install WordPress form tidied.** Numbered steps (plan, web address, site details, options), address choices as cards, and radio buttons that stay aligned whatever the theme does to inputs.

### Changes
- **New hosting is set up automatically, as in Cielo 1.x.** Hosting bought without a domain gets its cPanel account straight away on a random address (for example k2x9ab.cielocloud.xyz) and the login email goes out. New settings: "Set up new hosting automatically" and "Address for new hosting" (defaults to the 1.x system subdomain).

## 2.0.3 (2026-12-04)

Switch the WordPress tab between "By plan" and "All sites", with cPanel login on every site.

### Changes
- **"By plan" / "All sites" switch.** The WordPress tab can show sites grouped by hosting plan, or one table of every site with its plan. The browser remembers the last view, and a new setting picks which view the tab opens on.
- **cPanel button on every site.** Sites on hosting plans have WP Admin, cPanel and Change domain buttons in both views and on the plan's own page. cPanel opens without a password (WHM user session); a new "One-click cPanel login" setting turns it off.
- Site rows put the address and buttons on one line, and the empty card above the site list is gone.

## 2.0.2 (2026-12-03)

One list of WordPress sites for the WordPress tab and each hosting plan.

### Changes
- **One list of WordPress sites, two views.** The WordPress tab lists every site grouped by hosting plan (sorted by plan name), with one "Add WordPress site" form where you pick the plan, a "Buy hosting" button, plans that aren't set up yet, and external cPanel accounts. A plan's Manage page shows the same list for just that plan, with a link to all sites.
- External cPanel accounts moved from the Hosting tab to the WordPress tab (when that tab is on).

## 2.0.1 (2026-12-03)

Fixes for sites upgrading from Cielo 1.x, and a sturdier WordPress site scan.

### Fixes
- **WordPress site scan is sturdier.** Every domain's main folder is checked before any subfolder, so accounts with many domains no longer miss whole sites, and accounts where cPanel blocks the DomainInfo feature fall back to the older API (as Cielo 1.x did).
- **Upgrading from Cielo 1.x keeps your setup.** On the first admin page load, Cielo copies the 1.x settings (base domains and system subdomain, installers, WP Toolkit sets, PayPal mode, the `cielo` username prefix) into the Cielo settings tab, moves linked external cPanel accounts and client-installed site records to the add-on's own lists, and moves the old fleet-sync copies of sites to the trash. Nothing is deleted, and a notice lists what moved.

## 2.0.0

Cielo Hosting Solution is now an add-on for SkyHS Hosting Solution instead of a fork of it. It needs SkyHS 1.0.8 or later with a few small Cielo hooks. Either install the patched SkyHS build (released as `skyhs-<version>-cielo.<n>`), or let Cielo add the hooks to the SkyHS you already have.

- **Patches an installed SkyHS:** on activation, Cielo adds its hooks to stock SkyHS 1.0.8 (originals are backed up to `uploads/cielohs-skyhs-backup`). It re-applies them after SkyHS updates itself, and refuses to touch a SkyHS version whose code it doesn't recognise. "Patch SkyHS now" and "Undo" are on the Cielo settings tab.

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
