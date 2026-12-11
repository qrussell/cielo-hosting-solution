# Tests

## Unit tests (no WordPress)

`composer test` runs `tests/*Test.php` on small WordPress and SkyHS stand-ins
(`tests/stubs/`). The SkyHS tests use `tests/fixtures/skyhs-1.0.8`. Set
`SKYHS_DIR` to point them at another SkyHS copy.

## Integration tests (real WordPress)

`tests/Integration/` runs Cielo in the WordPress test suite with WooCommerce and
SkyHS active. Cielo's patcher patches the stock SkyHS first, as activation does.
They need a MySQL or MariaDB database that may be emptied:

```sh
composer install
bin/install-test-plugins.sh [path/to/wp-test-fixtures]
WP_TESTS_DB_USER=root WP_TESTS_DB_PASS=root composer test:integration
```

`bin/install-test-plugins.sh` takes SkyHS and WooCommerce from a checkout of the
private `lab/wp-test-fixtures` project (`plugins/<slug>/*.zip`) when given one.
Otherwise it downloads the pinned versions from wordpress.org.

`CIELO_TEST_THEME=Divi` runs everything with Divi active. Unzip Divi into
`vendor/johnpbloch/wordpress-core/wp-content/themes/` first. CI does this with
Divi 4 and Divi 5 from wp-test-fixtures (the `integration-divi` job).
`tests/Integration/DiviTest.php` runs only then.
