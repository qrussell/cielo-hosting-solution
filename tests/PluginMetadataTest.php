<?php
use PHPUnit\Framework\TestCase;

/**
 * Release metadata must agree, or the CI build and the updater go wrong.
 */
final class PluginMetadataTest extends TestCase {

	private function main_file(): string {
		return (string) file_get_contents( CIELO_TEST_ROOT . '/cielo-hosting-solution.php' );
	}

	private function header( string $name ): string {
		$this->assertSame( 1, preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', $this->main_file(), $m ), "Missing $name header" );
		return trim( $m[1] );
	}

	public function test_version_is_the_same_everywhere(): void {
		$version = $this->header( 'Version' );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+(-(beta|rc)\.\d+)?$/', $version );

		$this->assertSame( 1, preg_match( "/define\(\s*'CIELOHS_VERSION',\s*'([^']+)'/", $this->main_file(), $m ) );
		$this->assertSame( $version, $m[1], 'CIELOHS_VERSION must match the Version header' );

		$readme = (string) file_get_contents( CIELO_TEST_ROOT . '/readme.txt' );
		$this->assertSame( 1, preg_match( '/^Stable tag:\s*(\S+)/m', $readme, $m ) );
		$this->assertSame( $version, $m[1], 'readme.txt Stable tag must match the Version header' );
	}

	public function test_updater_points_at_github_release_assets(): void {
		$this->assertFileExists( CIELO_TEST_ROOT . '/plugin-update-checker/plugin-update-checker.php' );
		$this->assertStringContainsString( "https://github.com/qrussell/cielo-hosting-solution/", $this->main_file() );
		$this->assertStringContainsString( "enableReleaseAssets( '/cielo-hosting-solution\\.zip$/' )", $this->main_file() );
		$this->assertDoesNotMatchRegularExpression( '/^[ \t\/*#@]*Update URI:\s*false\s*$/mi', $this->main_file(), 'Update URI: false turns updates off' );
	}

	public function test_changelog_has_a_section_for_the_current_version(): void {
		$changelog = (string) file_get_contents( CIELO_TEST_ROOT . '/CHANGELOG.md' );
		$this->assertMatchesRegularExpression( '/^## ' . preg_quote( $this->header( 'Version' ), '/' ) . '\b/m', $changelog );
	}
}
