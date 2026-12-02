# Cielo patch set for SkyHS

This branch (`skyhs-upstream`) holds stock SkyHS releases plus a small set of
extension hooks that the Cielo Hosting Solution add-on (`main` branch) needs.
Every patch is its own commit on top of the stock import, so it can be
re-applied with `git cherry-pick` on each new SkyHS release.

The patched plugin defines `SKYHSHOSO_CIELO_HOOKS` (currently `2`). The add-on
checks that constant and shows an admin notice when the hooks are missing.

## Hooks

| Hook | Type | File | Purpose |
|---|---|---|---|
| `skyhshoso_hosting_detail_after( $hosting_id )` | action | `includes/class-skyhshoso-dashboard-shortcode.php` (`render_hosting_tab`) | Extra panels below the client hosting detail (Cielo: WordPress site management) |
| `skyhshoso_hosting_tab_before_list( $user_id )` | action | same file | Actions or panels above the client hosting list (Cielo: connected external cPanel accounts) |
| `skyhshoso_new_account_args( $params, $hosting_id )` | filter | `includes/class-whm-integration.php` (`create_whm_account`) | Adjust WHM `createacct` arguments (Cielo: contact email of the hosting owner, username rules) |
| `skyhshoso_dashboard_tabs( $tabs )` | filter | `includes/class-skyhshoso-dashboard-shortcode.php` (`render_dashboard`) | Register client dashboard tabs: `slug => [ 'title', 'subtitle' ]` (since hooks version 2; Cielo: the all-sites "WordPress" tab) |
| `skyhshoso_dashboard_tab_{slug}()` | action | same file | Content of a registered add-on tab (logged-in users only) |
| `skyhshoso_dashboard_nav_items( $items )` | filter | `includes/class-skyhshoso-customize.php` (`get_dashboard_nav_items`) | Add, hide or reorder client dashboard menu items (Cielo: add its tab, optionally hide the billed WP Sites tab) |

Plus a header change: `Update URI` points away from wordpress.org, so WordPress
never replaces the patched plugin with the stock one. Updates are installed by
hand from this branch's releases.

## Upgrading to a new SkyHS release

1. `git checkout skyhs-upstream`
2. Find the stock import commit of the previous release and the patch commits
   after it: `git log --oneline`.
3. Replace the tree with the new stock release in one commit:
   ```bash
   git rm -rq . && git clean -fdxq
   unzip ../skyhs-hosting-solution.X.Y.Z.zip && mv skyhs-hosting-solution/* . && rmdir skyhs-hosting-solution
   git add -A && git commit -m "SkyHS X.Y.Z (stock)"
   ```
4. `git cherry-pick <patch commits>`; fix any conflict by hand (each patch is a
   few lines).
5. Check: `grep -rn "Cielo patch" --include=*.php .` lists every hook, and
   `php -l` passes on the changed files.
6. Smoke test on a staging site with the add-on active: hosting list shows the
   external cPanel panel, a hosting detail shows the WordPress sites panel, the Cielo WordPress tab
   shows in the dashboard menu, and
   a new account gets the owner's contact email.
7. Tag the release `skyhs-X.Y.Z-cielo.N` (N starts at 1, bump for patch-only
   changes).

## Sending the hooks upstream

These hooks are generic. If the SkyHS author accepts them, this branch can go
back to stock SkyHS and the add-on keeps working unchanged.
