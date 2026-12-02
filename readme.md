# Cielo Hosting Solution

Add-on for SkyHS Hosting Solution: several WordPress sites per cPanel account, external cPanel accounts, a WordPress fleet view for admins, and PayPal-friendly hosting checkout. It needs SkyHS 1.0.8 or later with the Cielo hook patches, which live on the `skyhs-upstream` branch.

- WordPress readme (features, changelog): [readme.txt](readme.txt)
- Change history and release notes: [CHANGELOG.md](CHANGELOG.md)
- How releases are built and published: [docs/RELEASING.md](docs/RELEASING.md)

GitLab (`gitlab.cielocloud.dev/lab/cielo-hosting-solution`) is the main repository and mirrors `main` and version tags to GitHub. Make changes through a merge request on GitLab.

## Development

```bash
composer install
composer test        # PHPUnit
composer lint        # blocking PHPCS rules (phpcs.xml.dist)
composer lint:wpcs   # full WordPress Coding Standards report, informational
bin/build-zip.sh     # builds dist/cielo-hosting-solution.zip
```
