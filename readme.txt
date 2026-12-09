=== Cielo Hosting Solution ===
Contributors: qrussell
Tags: hosting, whm, cpanel, wordpress, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: skyhs-hosting-solution
Stable tag: 2.0.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress site management for SkyHS Hosting Solution: every client site across every hosting plan, in one place.

== Description ==

Cielo Hosting Solution is an add-on for SkyHS Hosting Solution. SkyHS sells and provisions cPanel hosting from WooCommerce. Cielo adds what hosting clients and admins need to run WordPress sites on that hosting, without leaving your site.

Showcase and screenshots: [cielohs.cielocloud.org](https://cielohs.cielocloud.org/)

= For your clients =

* **One WordPress tab for every site.** Switch between **By plan** (sites grouped under each hosting plan) and **All sites** (one table of every site with its plan). Plans that aren't set up yet, billed WordPress site plans and connected external cPanel accounts show on the same tab.
* **One-click logins.** Every site has **WP Admin** (logs straight into the site's dashboard) and **cPanel** (opens the plan's cPanel without a password) buttons.
* **Add WordPress sites to a plan.** A step-by-step form installs WordPress with WP Toolkit or Installatron on a free address under your domains, the client's own domain, or the plan's main domain. Optional WP Toolkit plugin sets give new sites a starter kit. You can cap how many sites each plan holds.
* **Change a site's domain.** Moves a site to a new domain and updates its WordPress addresses.
* **Hosting without a domain is set up straight away** on a random address (for example k2x9ab.yourdomain.com), and the login email goes out. Clients can add their own domain later.
* **Account access.** Hosting owners can reset their cPanel password and, if you allow it, turn SSH on or off.
* **External cPanel accounts.** Clients can connect cPanel accounts hosted elsewhere with an API token and manage the WordPress sites there too.
* **Shared access.** People the owner invites through SkyHS see and manage the same plans.

= For admins =

* **WordPress Fleet page:** every WordPress install on every WHM server, grouped by cPanel account, with the subscription that pays for it, plus an optional tab for SkyHS billed site plans. Each tab can be turned off.
* **Choose your model** under SkyHS > Settings > Cielo: sites included with hosting, billed per site (SkyHS site plans), or both. Every client panel and admin tab has its own switch.
* **Scan details:** under each plan's site list, admins see which domains and folders were checked and any server error, so a missing site is easy to explain.
* **Self-healing plans:** if a plan names a cPanel account that doesn't exist, Cielo re-links it to the account that owns the plan's domain, or says exactly what's missing.
* **PayPal-friendly checkout:** an optional strict cart mode checks out one hosting subscription at a time, for PayPal accounts without Reference Transactions.
* **Upgrades from Cielo 1.x** keep your settings, external cPanel accounts and client site records.

= How it works with SkyHS =

Cielo runs on top of an unmodified SkyHS. It needs a few small hooks in SkyHS (Cielo hooks version 2). When Cielo is activated it adds them to the installed SkyHS itself, keeps a backup with an Undo button, and puts them back after SkyHS updates. You can also install the patched SkyHS build from the Cielo releases. Nothing in SkyHS's own data changes.

= Requirements =

* WordPress 6.5 or later and PHP 7.4 or later.
* SkyHS Hosting Solution 1.0.8 or later, with WooCommerce.
* One or more WHM/cPanel servers added in SkyHS, with a WHM API token.
* For one-click WordPress installs: WP Toolkit or Installatron on the server.
* For free addresses: a base domain with a wildcard DNS record pointing at your servers.

== Installation ==

1. Install and set up SkyHS Hosting Solution, with at least one WHM server.
2. Download `cielo-hosting-solution.zip` from the [latest release](https://github.com/qrussell/cielo-hosting-solution/releases/latest) and upload it under Plugins > Add New > Upload Plugin.
3. Activate Cielo Hosting Solution. If SkyHS doesn't have the Cielo hooks yet, Cielo adds them and shows a notice (you can undo it from the Cielo settings).
4. Go to SkyHS > Settings > Cielo. Add your base domains, pick the WordPress sites model, choose the installers clients may use, and turn panels on or off.
5. Open the client dashboard as a client: the new **WordPress** tab sits next to **Hosting**.

Updates arrive in the normal WordPress Updates screen from the GitHub releases.

== Frequently Asked Questions ==

= Does Cielo change SkyHS? =

Only by adding small hook points to SkyHS's files, which Cielo backs up first and can undo. It doesn't change SkyHS's settings or data.

= A client's site doesn't show in the WordPress tab. Why? =

Open the WordPress tab as an admin and expand **Scan details** under that plan. It lists the cPanel account, the domains and folders checked, what WP Toolkit returned and any server error.

= Are sites added from a plan billed separately? =

No. Sites added to a hosting plan are covered by that plan. To sell sites one by one, use SkyHS's WordPress site plans and pick "Billed per site" or "Both" in the Cielo settings.

= Can I turn features off? =

Yes. Every client panel, button and admin tab has its own switch under SkyHS > Settings > Cielo.

= Which control panels are supported? =

WHM/cPanel. HestiaCP and WordOps are on the roadmap.

== Changelog ==

= 2.0.8 =
* Change: author name is Cielo Cloud Plugins, as on cielocloud.org.

= 2.0.7 =
* New: admins can create a hosting plan's missing cPanel account with one click from the WordPress tab.
* Change: author is CieloCloud Plugins (links to cielocloud.org); plugin home page is the showcase site.
* Change: tested up to WordPress 7.2.

= 2.0.6 =
* Change: the View details window explains what the add-on does, with requirements, installation steps and a FAQ.
* Change: the author name links to cielohs.cielocloud.org.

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
