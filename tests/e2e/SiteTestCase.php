<?php
/**
 * Base class for tests that send HTTP requests to the local test site.
 *
 * Assertions on HTML pages never print the page, which can hold a signed-in
 * user's nonces.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\E2E;

// These tests run outside WordPress.
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPressVIPMinimum.Functions.RestrictedFunctions, WordPress.PHP.DiscouragedPHPFunctions

require_once __DIR__ . '/../../vendor/autoload.php';

abstract class SiteTestCase extends \PHPUnit\Framework\TestCase {
	protected const BASE = 'http://localhost:8911';

	/** IDs of the seeded posts. */
	protected static array $ids;

	public static function setUpBeforeClass(): void {
		$output = self::wp( 'eval-file tests/e2e/seed.php' );
		if ( ! preg_match( '/^SEEDED (.+)$/m', $output, $seeded ) ) {
			throw new \RuntimeException( "Seeding did not finish:\n$output" );
		}
		self::$ids = json_decode( $seeded[1], true );
	}

	protected static function wp( string $command ): string {
		$plugin = escapeshellarg( 'wp-content/plugins/' . basename( dirname( __DIR__, 2 ) ) );
		exec( "npx wp-env run cli --config=.wp-env.test.json --env-cwd=$plugin wp $command </dev/null 2>&1", $lines, $status );
		if ( 0 !== $status ) {
			throw new \RuntimeException( implode( "\n", $lines ) );
		}
		return implode( "\n", $lines );
	}

	/** Send a request without following redirects. */
	protected static function request( string $url, string $cookie = '', array $headers = array(), ?string $post = null ): array {
		$response = array(
			'content-type'  => '',
			'cache-control' => '',
			'location'      => '',
			'vary'          => '',
			'cookies'       => array(),
		);
		$curl     = curl_init( str_starts_with( $url, '/' ) ? self::BASE . $url : $url );
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_COOKIE         => $cookie,
				CURLOPT_HTTPHEADER     => $headers,
				CURLOPT_HEADERFUNCTION => static function ( $curl, string $line ) use ( &$response ): int {
					list( $name, $value ) = array_pad( explode( ':', $line, 2 ), 2, '' );
					$name                 = strtolower( $name );
					if ( 'set-cookie' === $name ) {
						$response['cookies'][] = trim( explode( ';', $value )[0] );
					} elseif ( isset( $response[ $name ] ) ) {
						$response[ $name ] = trim( $value );
					}
					return strlen( $line );
				},
			)
		);
		if ( null !== $post ) {
			curl_setopt( $curl, CURLOPT_POSTFIELDS, $post );
		}
		$response['body'] = curl_exec( $curl );
		if ( false === $response['body'] ) {
			throw new \RuntimeException( 'The test site did not answer.' );
		}
		$response['status'] = curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
		return $response;
	}

	/** Request a post's Markdown through the path, query or Accept route. */
	protected static function visit( string $route, string $slug, string $cookie = '' ): array {
		$url = array(
			'path'   => "/$slug/markdown",
			'query'  => "/$slug/?markdown=true",
			'accept' => "/$slug/",
		)[ $route ];
		return self::request( $url, $cookie, 'accept' === $route ? array( 'Accept: text/markdown' ) : array() );
	}

	/** Sign in to a disposable local account. */
	protected static function sign_in( string $user ): string {
		$form     = http_build_query(
			array(
				'log'        => $user,
				'pwd'        => 'password',
				'testcookie' => '1',
			)
		);
		$response = self::request( '/wp-login.php', 'wordpress_test_cookie=WP%20Cookie%20check', array(), $form );
		$cookie   = implode( '; ', $response['cookies'] );
		if ( ! str_contains( $cookie, 'wordpress_logged_in_' ) ) {
			throw new \RuntimeException( 'Local sign-in failed.' );
		}
		return $cookie;
	}

	/** Save an autosave as the editor does, and return WordPress's preview link. */
	protected static function autosave( string $cookie, int $post_id, array $post ): string {
		$nonce    = self::request( '/wp-admin/admin-ajax.php?action=rest-nonce', $cookie )['body'];
		$response = self::request( "/?rest_route=/wp/v2/posts/$post_id/autosaves", $cookie, array( "X-WP-Nonce: $nonce", 'Content-Type: application/json' ), json_encode( $post ) );
		return json_decode( $response['body'], true )['preview_link'];
	}

	protected function assertMarkdown( array $response, string $title, string $expected ): void {
		$this->assertSame( 200, $response['status'] );
		$this->assertStringStartsWith( 'text/markdown', $response['content-type'] );
		$this->assertSame( $expected, trim( explode( "\n# $title\n\n", $response['body'] )[1] ?? '' ) );
	}

	protected function assertShared( array $response ): void {
		$this->assertDoesNotMatchRegularExpression( '/private|no-store/', $response['cache-control'] );
	}

	protected function assertPrivate( array $response ): void {
		$this->assertStringContainsString( 'private', $response['cache-control'] );
		$this->assertStringContainsString( 'no-store', $response['cache-control'] );
	}

	protected function assertAbsent( string $pattern, array $response ): void {
		$this->assertSame( 0, preg_match( $pattern, $response['body'] ), "The response contains $pattern." );
	}

	protected static function words( int $count ): string {
		return implode( ' ', array_map( static fn( int $number ): string => "word$number", range( 1, $count ) ) );
	}
}
