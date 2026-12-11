#!/bin/sh
# Installs the plugins the integration tests run Cielo with (WooCommerce and
# SkyHS) into the test WordPress under vendor/, fresh each time, so SkyHS is
# always stock before Cielo patches it.
#
# Usage: bin/install-test-plugins.sh [FIXTURES_DIR]
#
# FIXTURES_DIR is a checkout of the private lab/wp-test-fixtures project. Its
# plugins/<slug>/*.zip is used when there (the newest file name wins);
# otherwise the pinned version below comes from wordpress.org.
set -eu

FIXTURES="${1:-}"
PLUGINS="vendor/johnpbloch/wordpress-core/wp-content/plugins"
SKYHS_VERSION="${SKYHS_VERSION:-1.0.9}"
WC_VERSION="${WC_VERSION:-11.3.1}"

[ -d "$PLUGINS" ] || { echo "No test WordPress in $PLUGINS: run composer install first." >&2; exit 1; }

install_plugin() {
	slug="$1"
	version="$2"
	zip=""
	if [ -n "$FIXTURES" ] && [ -d "$FIXTURES/plugins/$slug" ]; then
		zip=$(ls "$FIXTURES/plugins/$slug/"*.zip 2>/dev/null | sort -V | tail -n 1 || true)
	fi
	if [ -n "$zip" ]; then
		echo "$slug: $zip (wp-test-fixtures)"
	else
		zip="/tmp/$slug.$version.zip"
		echo "$slug: $version from wordpress.org"
		url="https://downloads.wordpress.org/plugin/$slug.$version.zip"
		if command -v curl > /dev/null; then
			curl --fail --silent --show-error --location -o "$zip" "$url"
		else
			wget -q -O "$zip" "$url"
		fi
	fi
	rm -rf "${PLUGINS:?}/$slug"
	unzip -q -o "$zip" -d "$PLUGINS"
	grep -m 1 -i '^[ *]*Version:' "$PLUGINS/$slug/$3" | sed "s/^[ *]*/  $slug /"
}

install_plugin woocommerce "$WC_VERSION" woocommerce.php
install_plugin skyhs-hosting-solution "$SKYHS_VERSION" skyhs-hosting-solution.php
