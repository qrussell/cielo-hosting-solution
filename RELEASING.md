# Releasing Cielo Hosting Solution

GitLab (`gitlab.cielocloud.dev/lab/cielo-hosting-solution`) is the main repository. A push mirror copies `main` and `v*` tags to GitHub (`qrussell/cielo-hosting-solution`). Never push to GitHub directly. Each site builds its own release from the same tag:

| Where  | What runs                         | Result                                                                    |
|--------|-----------------------------------|---------------------------------------------------------------------------|
| GitLab | `.gitlab-ci.yml`                  | GitLab release, zip in the project's package registry                     |
| GitHub | `.github/workflows/release.yml`   | GitHub release with `cielo-hosting-solution.zip` (used by the auto-updater) |

Both run `bin/build-zip.sh`, so the zips have the same contents, and both publish `bin/release-notes.sh`, so the notes match.

On merge requests and `main`, GitLab also runs the checks: PHP syntax on 7.4 and 8.3, the PHPUnit tests, the blocking PHPCS rules in `phpcs.xml.dist`, and a full WordPress Coding Standards report that is allowed to fail. The GitHub workflow runs the same checks on the tag before it releases.

The plugin's updater (plugin-update-checker, loaded from `cielo-hosting-solution.php`) reads the latest GitHub release and installs its `cielo-hosting-solution.zip` asset. While the GitHub repository is private, sites can only see updates if the updater is given a GitHub token.

## Cutting a release

All code changes for the release must already be merged. Do the bump in a `release/X.Y.Z` branch with one commit, "Release X.Y.Z: <headline>", through a merge request.

1. Bump the version in two places:
   - `Version:` and `CIELOHS_VERSION` in `cielo-hosting-solution.php`
   - `Stable tag:` in `readme.txt` (and `Tested up to:` if WordPress compatibility changed)
2. Write the release notes in two places, with the same changes in each:
   - a `## X.Y.Z (YYYY-MM-DD)` section at the top of `CHANGELOG.md`: a one-line summary, then `### New`, `### Security`, `### Fixes`, `### Under the hood`, `### Upgrading` as needed. This section becomes the release notes on **both** GitLab and GitHub, word for word, so write for site owners and use full links (not `docs/...` paths).
   - a short `= X.Y.Z =` entry under `== Changelog ==` in `readme.txt`, for WordPress.

   `bin/release-notes.sh X.Y.Z` prints exactly what the release pages will show. If you later edit an old CHANGELOG section, run the **Sync release notes** workflow on GitHub (Actions tab) to update the GitHub release pages, and update the GitLab release description to match.
3. Check, then merge the release merge request on GitLab:

   ```bash
   bin/release-notes.sh X.Y.Z
   RELEASE_TAG=vX.Y.Z bin/build-zip.sh && unzip -l dist/cielo-hosting-solution.zip
   ```

4. Tag the merge commit on `main` with an annotated tag and push it to GitLab:

   ```bash
   git fetch origin main && git checkout origin/main
   git tag -a vX.Y.Z -m "Cielo Hosting Solution X.Y.Z"
   git push origin vX.Y.Z
   ```

The build fails if the tag doesn't match the `Version:` header, `CIELOHS_VERSION` or the `Stable tag`.

To build a zip locally, run `bin/build-zip.sh` on Linux, macOS or Git Bash, or `build-zip.ps1` on Windows. To run the checks: `composer install`, then `composer test`, `composer lint` and `composer lint:wpcs`.

## Verifying

- GitLab: the tag pipeline's `build` job uploads the zip to the package registry and `release` creates the release.
- GitHub: the mirror pushes the tag within about a minute and the **Release** workflow runs. `releases/latest` must show the new tag with exactly one asset, `cielo-hosting-solution.zip`.
- The GitLab release description and the GitHub release body should both equal `bin/release-notes.sh X.Y.Z`.

## One-time setup

### GitLab

- **Runner:** the jobs use the instance's shared Docker runner with the `php`, `composer:2`, `debian:bookworm-slim` and `registry.gitlab.com/gitlab-org/release-cli` images. It needs outbound HTTPS to Docker Hub, `registry.gitlab.com`, Packagist and GitHub (Composer downloads).
- **Protected branch:** `main`, allowed to push: No one, allowed to merge: Maintainers.
- **Protected tags:** `v*`, allowed to create: Maintainers.

### Push mirror to GitHub

Under **Settings → Repository → Mirroring repositories**:

- URL: `https://github.com/qrussell/cielo-hosting-solution.git`
- Direction: Push, "Mirror only protected branches" on
- Password: a GitHub fine-grained token for that repo with **Contents: Read and write** and **Workflows: Read and write**. Without the Workflows permission, GitHub rejects pushes that change `.github/workflows/`.

On GitHub, make sure Actions are enabled for the repository (**Settings → Actions → General**). The workflows use the built-in `GITHUB_TOKEN`, so they need no secrets.

## Showcase page (GitHub Pages)

`docs/` is the public showcase site, served by GitHub Pages from `main` at https://cielocloudhs.cielocloud.org (`docs/CNAME`; edit it only here in GitLab, keep it one line, never delete it). Everything in `docs/` is public, so keep maintainer notes like this file out of it.

After a release is tagged and its GitHub zip downloads, update the page in its own MR (not the release MR):

1. Set `data-version` on `<html>` and the hard-coded `js-version` spans to the new version (with JS off, the hard-coded text shows).
2. Add the new release card at the top of the `#changelog` timeline with the `Latest` tag and a link to its release notes; take `Latest` and `ch-latest` off the previous card.
3. Change any requirement in the page's `REQ` object if `Requires at least`, `Tested up to`, `Requires PHP` or `CIELOHS_MIN_SKYHS` changed.

The `showcase-version` CI job fails when the page's version differs from the newest `v*` tag, so the page never runs ahead of a release or lags behind one for long.
