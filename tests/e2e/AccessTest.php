<?php
/**
 * WordPress's access rules apply to Markdown.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\E2E;

class AccessTest extends SiteTestCase {
	private const ROUTES = array( 'path', 'query', 'accept' );

	private static string $reader;
	private static string $admin;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::$reader = self::sign_in( 'reader' );
		self::$admin  = self::sign_in( 'admin' );
	}

	/** A zero status accepts any redirect or not-found. */
	private function assertDenied( array $response, int $status ): void {
		if ( $status ) {
			$this->assertSame( $status, $response['status'] );
		} else {
			$this->assertContains( $response['status'], array( 301, 302, 404 ) );
		}
		$this->assertStringNotContainsString( 'markdown', $response['content-type'] );
		$this->assertAbsent( '/Restricted text|Autosaved text/', $response );
	}

	public function test_anonymous_users_and_readers_cannot_get_restricted_posts(): void {
		$draft   = self::$ids['draft'];
		$queries = array( "p=$draft", 'p=' . self::$ids['private'], 'p=' . self::$ids['internal'] . '&post_type=cfa_internal', "s=none&p=$draft" );
		foreach ( array( '', self::$reader ) as $cookie ) {
			foreach ( self::ROUTES as $route ) {
				$this->assertDenied( self::visit( $route, 'cfa-password', $cookie ), 403 );
				// WordPress may answer an unreadable pretty URL with a redirect guess.
				$this->assertDenied( self::visit( $route, 'cfa-private', $cookie ), 'path' === $route ? 0 : 404 );
			}
			foreach ( $queries as $query ) {
				$this->assertDenied( self::request( "/?$query&markdown=true", $cookie ), 404 );
			}
		}
	}

	public function test_an_administrator_gets_restricted_posts_uncached(): void {
		foreach ( self::ROUTES as $route ) {
			foreach ( array(
				'cfa-password' => 'Protected: cfa-password',
				'cfa-private'  => 'Private: cfa-private',
			) as $slug => $title ) {
				$response = self::visit( $route, $slug, self::$admin );
				$this->assertMarkdown( $response, $title, 'Restricted text.' );
				$this->assertPrivate( $response );
			}
		}
		$draft = self::request( '/?p=' . self::$ids['draft'] . '&markdown=true', self::$admin );
		$this->assertMarkdown( $draft, 'cfa-draft', 'Restricted text.' );
		$this->assertPrivate( $draft );
		$this->assertDenied( self::request( '/?p=' . self::$ids['internal'] . '&post_type=cfa_internal&markdown=true', self::$admin ), 404 );
	}

	public function test_the_post_password_unlocks_markdown_without_caching_it(): void {
		$form   = http_build_query( array( 'post_password' => 'open-sesame' ) );
		$unlock = self::request( '/wp-login.php?action=postpass', '', array( 'Referer: ' . self::BASE . '/cfa-password/' ), $form );
		$cookie = implode( '; ', $unlock['cookies'] );
		foreach ( self::ROUTES as $route ) {
			$response = self::visit( $route, 'cfa-password', $cookie );
			$this->assertSame( 200, $response['status'] );
			$this->assertStringContainsString( 'Restricted text.', $response['body'] );
			$this->assertPrivate( $response );
		}
	}

	public function test_a_preview_shows_the_autosave_only_to_its_editor(): void {
		// The editor sends the title along with the content.
		$link     = self::autosave(
			self::$admin,
			self::$ids['previewed'],
			array(
				'title'   => 'cfa-previewed',
				'content' => '<!-- wp:paragraph --><p>Autosaved text.</p><!-- /wp:paragraph -->',
			)
		);
		$response = self::request( "$link&markdown=true", self::$admin );
		$this->assertMarkdown( $response, 'cfa-previewed', 'Autosaved text.' );
		$this->assertPrivate( $response );
		$this->assertDenied( self::request( "$link&markdown=true" ), 403 );
	}

	public function test_nested_pages_and_a_child_page_named_markdown_resolve(): void {
		$this->assertMarkdown( self::request( '/cfa-parent/cfa-child/markdown' ), 'cfa-child', 'Child text.' );
		$child = self::request( '/cfa-owner/markdown/' );
		$this->assertStringStartsWith( 'text/html', $child['content-type'] );
		$this->assertTrue( str_contains( $child['body'], 'Page named markdown.' ) );
		$this->assertMarkdown( self::request( '/cfa-owner/?markdown=true' ), 'cfa-owner', 'Owner text.' );
	}

	public function test_the_posts_page_has_no_markdown(): void {
		self::wp( 'option update page_for_posts ' . self::$ids['blog'] );
		self::wp( 'option update show_on_front page' );
		try {
			// WordPress may answer the unreadable URL with a redirect to the page.
			$this->assertDenied( self::request( '/cfa-blog/markdown' ), 0 );
			$this->assertStringNotContainsString( 'markdown', self::request( '/cfa-blog/?markdown=true' )['content-type'] );
		} finally {
			self::wp( 'option update show_on_front posts' );
			self::wp( 'option update page_for_posts 0' );
		}
	}

	public function test_a_static_front_page_serves_markdown(): void {
		self::wp( 'option update page_on_front ' . self::$ids['front'] );
		self::wp( 'option update show_on_front page' );
		try {
			foreach ( array( self::request( '/?markdown=true' ), self::request( '/', '', array( 'Accept: text/markdown' ) ) ) as $response ) {
				$this->assertMarkdown( $response, 'cfa-front', 'Front page text.' );
				$this->assertShared( $response );
			}
		} finally {
			self::wp( 'option update show_on_front posts' );
		}
	}
}
