=== Cielo Hosting Solution ===
Contributors: qrussell
Tags: hosting, whm, cpanel, wordpress, woocommerce
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 7.4
Requires Plugins: skyhs-hosting-solution
Stable tag: 2.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress site management for SkyHS Hosting Solution on WHM/cPanel servers.

== Description ==

An add-on for SkyHS Hosting Solution. It adds to the SkyHS client dashboard and admin:

* Free subdomain setup on a configured base domain.
* Install WordPress with WP Toolkit or Installatron, log in to it with one click, and change its domain.
* Reset the cPanel password and, if allowed, turn on SSH.
* Link external cPanel accounts and manage their WordPress sites.
* A "WordPress Fleet" admin page listing WordPress installs on every WHM server with their billing, with an optional tab for managing billed WordPress site records.
* A strict PayPal cart mode where hosting plans are checked out on their own.

* An "All WordPress Sites" client tab across every hosting account.

Choose how clients get WordPress sites under SkyHS > Settings > Cielo: included with hosting, billed per site (SkyHS site plans), or both. Every client panel and admin tab can be turned on or off.

Requires SkyHS Hosting Solution 1.0.8 or later with the Cielo hooks (hooks version 2). On activation Cielo adds them to an installed stock SkyHS 1.0.8 itself (with a backup and an Undo button), or you can install the patched SkyHS build from the Cielo releases.

== Changelog ==

= 2.0.5 =
* Fix: plans linked to a cPanel account that doesn't exist are re-linked to the account that owns their domain, or the error names the missing account.
* Fix: an account's domains are read from WHM when cPanel won't list them.

= 2.0.4 =
* Fix: WordPress sites on hosting plans are found reliably; sites added from a plan always show; admins see scan details.
* Fix: the Install WordPress form is laid out in clear steps with aligned options.
* Change: hosting bought without a domain is set up automatically on a random address, as in Cielo 1.x (can be turned off).

= 2.0.3 =
* Change: the WordPress tab switches between By plan and All sites (one table of every site); admins pick the default view.
* Change: every site on a hosting plan has a one-click cPanel button next to WP Admin and Change domain (can be turned off).

= 2.0.2 =
* Change: the WordPress tab groups sites by hosting plan with one Add WordPress site form (pick the plan) and a Buy hosting button; each plan's page shows the same list for that plan.
* Change: external cPanel accounts moved to the WordPress tab.

= 2.0.1 =
* Fix: upgrading from Cielo 1.x copies its settings, external cPanel accounts and client site records into 2.0 (once, nothing deleted).
* Fix: the WordPress site scan checks every domain before subfolders, and works when cPanel blocks DomainInfo.

= 2.0.0 =
* Rebuilt as an add-on for SkyHS Hosting Solution. See CHANGELOG.md.
