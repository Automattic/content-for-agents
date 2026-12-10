<?php
/**
 * Markdown includes only what the page would for the same user.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\E2E;

class PaywallTest extends SiteTestCase {
	/** Text that only a paying member may receive. */
	private const PROTECTED_TEXT = '/Protected body|CB-PROTECTED|Hidden line|CB-FULL|Pattern text/';
	private const FULL           = "Free intro.\n\nProtected body.\n\nCB-PROTECTED";

	private static array $cookies = array( 'anonymous' => '' );

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::$cookies['reader'] = self::sign_in( 'reader' );
		self::$cookies['member'] = self::sign_in( 'member' );
	}

	public function routes(): array {
		return array(
			'path'   => array( 'path' ),
			'query'  => array( 'query' ),
			'accept' => array( 'accept' ),
		);
	}

	public function routes_and_visitors(): array {
		$cases = array();
		foreach ( array_keys( $this->routes() ) as $route ) {
			foreach ( array( 'anonymous', 'reader' ) as $visitor ) {
				$cases[ "$route, $visitor" ] = array( $route, $visitor );
			}
		}
		return $cases;
	}

	/** @dataProvider routes_and_visitors */
	public function test_without_payment_only_the_teaser_is_served( string $route, string $visitor ): void {
		$response = self::visit( $route, 'cfa-replace', self::$cookies[ $visitor ] );
		$this->assertMarkdown( $response, 'cfa-replace', 'Members only.' );
		$this->assertAbsent( self::PROTECTED_TEXT, $response );
		'anonymous' === $visitor ? $this->assertShared( $response ) : $this->assertPrivate( $response );
	}

	/** @dataProvider routes_and_visitors */
	public function test_markdown_redirects_where_the_page_redirects( string $route, string $visitor ): void {
		$response = self::visit( $route, 'cfa-redirect', self::$cookies[ $visitor ] );
		$this->assertSame( 302, $response['status'] );
		$this->assertSame( self::BASE . '/join/', $response['location'] );
		$this->assertAbsent( self::PROTECTED_TEXT, $response );
	}

	/** A post the site answers as gone gets the page's response; a post answered with 403 stays Markdown with that status. */
	public function test_only_a_gone_post_hands_markdown_back_to_the_page(): void {
		$page = self::request( '/cfa-gone/' );
		$this->assertSame( 410, $page['status'] );
		foreach ( array( 'query', 'accept' ) as $route ) {
			$response = self::visit( $route, 'cfa-gone' );
			$this->assertSame( 410, $response['status'], $route );
			$this->assertSame( $page['content-type'], $response['content-type'], $route );

			$response = self::visit( $route, 'cfa-forbidden' );
			$this->assertSame( 403, $response['status'], $route );
			$this->assertStringStartsWith( 'text/markdown', $response['content-type'], $route );
			$this->assertStringEndsWith( "# cfa-forbidden\n\nProtected body.", trim( $response['body'] ), $route );
		}
	}

	public function test_a_redirect_to_the_same_post_keeps_markdown(): void {
		$https   = str_replace( 'http://', 'https://', self::BASE );
		$targets = array(
			'/cfa-canonical/markdown'               => self::BASE . '/cfa-canonical/?markdown=true',
			'/cfa-canonical/markdown?utm=1'         => self::BASE . '/cfa-canonical/?utm=1&markdown=true',
			'/cfa-canonical/markdown?form=relative' => '/cfa-canonical/?form=relative&markdown=true',
			'/cfa-canonical/markdown?form=https'    => $https . '/cfa-canonical/?form=https&markdown=true',
			'/markdown/markdown'                    => self::BASE . '/markdown/?markdown=true',
		);
		foreach ( $targets as $url => $target ) {
			$response = self::request( $url );
			$this->assertSame( 301, $response['status'], $url );
			$this->assertSame( $target, $response['location'], $url );
			$title = str_starts_with( $url, '/markdown/' ) ? 'markdown' : 'cfa-canonical';
			$this->assertMarkdown( self::request( str_replace( $https, self::BASE, $target ) ), $title, 'Protected body.' );
		}
	}

	/** A post named markdown serves its HTML page at /markdown/, and a redirect that sets markdown is left alone. */
	public function test_markdown_named_post_and_explicit_format_stay_html(): void {
		$page = self::request( '/markdown/' );
		$this->assertSame( 200, $page['status'] );
		$this->assertStringStartsWith( 'text/html', $page['content-type'] );

		$response = self::request( '/cfa-canonical/markdown?markdown=false' );
		$this->assertSame( 301, $response['status'] );
		$this->assertSame( self::BASE . '/cfa-canonical/?markdown=false', $response['location'] );
		$this->assertStringStartsWith( 'text/html', self::request( $response['location'] )['content-type'] );
	}

	/** @dataProvider routes */
	public function test_a_paying_member_gets_the_whole_post_uncached( string $route ): void {
		$response = self::visit( $route, 'cfa-replace', self::$cookies['member'] );
		$this->assertMarkdown( $response, 'cfa-replace', self::FULL );
		$this->assertPrivate( $response );
		$this->assertMarkdown( self::visit( $route, 'cfa-redirect', self::$cookies['member'] ), 'cfa-redirect', 'Protected body.' );
	}

	/** @dataProvider routes */
	public function test_an_open_post_is_cached_only_without_cookies( string $route ): void {
		$shared = self::visit( $route, 'cfa-open' );
		$this->assertMarkdown( $shared, 'cfa-open', 'Open body.' );
		$this->assertShared( $shared );
		$with_cookie = self::visit( $route, 'cfa-open', 'member_session=x' );
		$this->assertMarkdown( $with_cookie, 'cfa-open', 'Open body.' );
		$this->assertPrivate( $with_cookie );
	}

	public function gates(): array {
		return array(
			'replace-early'     => array( 'replace-early', 'Members only.', self::FULL ),
			'cut'               => array( 'cut', "Free intro.\n\nMembers only.", self::FULL ),
			'trim'              => array( 'trim', 'Free intro.', self::FULL ),
			'trim-inside-block' => array( 'trim-inside-block', 'Shown line.', 'CB-FULL' ),
			'wrapper'           => array( 'wrapper', 'Join.', 'CB-PROTECTED' ),
			'pattern'           => array( 'pattern', 'Free intro.', "Free intro.\n\nPattern text.\n\nCB-PROTECTED" ),
		);
	}

	/** @dataProvider gates */
	public function test_each_kind_of_gate_applies( string $name, string $teaser, string $whole ): void {
		foreach ( array( 'anonymous', 'reader' ) as $visitor ) {
			$response = self::request( "/cfa-$name/markdown", self::$cookies[ $visitor ] );
			$this->assertMarkdown( $response, "cfa-$name", $teaser );
			$this->assertAbsent( self::PROTECTED_TEXT, $response );
		}
		$this->assertMarkdown( self::request( "/cfa-$name/markdown", self::$cookies['member'] ), "cfa-$name", $whole );
	}

	/**
	 * @testWith ["broken-before"]
	 *           ["broken-after"]
	 */
	public function test_a_crashing_content_filter_fails_the_request( string $name ): void {
		foreach ( array( '', self::$cookies['member'] ) as $cookie ) {
			$response = self::request( "/cfa-$name/markdown", $cookie );
			$this->assertSame( 500, $response['status'] );
			$this->assertStringNotContainsString( 'markdown', $response['content-type'] );
			$this->assertAbsent( self::PROTECTED_TEXT, $response );
			$this->assertPrivate( $response );
		}
	}

	public function test_the_description_uses_the_excerpt(): void {
		$response = self::request( '/cfa-manual-excerpt/markdown' );
		$this->assertStringContainsString( '"description": "Hand-written summary."', $response['body'] );
		$this->assertAbsent( self::PROTECTED_TEXT, $response );
	}

	public function test_a_gate_that_is_off_for_excerpts_is_not_bypassed(): void {
		$response = self::request( '/cfa-excerpt-escape/markdown' );
		$this->assertStringContainsString( '"description": "Members only."', $response['body'] );
		$this->assertAbsent( self::PROTECTED_TEXT, $response );
	}

	public function test_without_an_excerpt_the_description_is_the_first_55_words(): void {
		$response = self::request( '/cfa-heading/markdown' );
		$this->assertStringContainsString( '"description": "Opening heading ' . self::words( 53 ) . ' […]"', $response['body'] );
	}

	public function test_the_description_leaves_out_hidden_and_suppressed_text(): void {
		$response = self::request( '/cfa-hidden-description/markdown' );
		$this->assertStringContainsString( '"description": "Shown description."', $response['body'] );
		$this->assertAbsent( '/HIDDENDESC|SUPPRESSEDDESC/', $response );
	}

	public function test_other_query_parameters_are_never_cached(): void {
		foreach ( array( 'token=x', 'utm_source=x' ) as $query ) {
			$response = self::request( "/cfa-open/markdown?$query" );
			$this->assertMarkdown( $response, 'cfa-open', 'Open body.' );
			$this->assertPrivate( $response );
		}
	}

	public function test_plain_permalinks_are_gated_and_cached_the_same_way(): void {
		self::wp( "rewrite structure ''" );
		try {
			$response = self::request( '/?p=' . self::$ids['replace'] . '&markdown=true' );
			$this->assertMarkdown( $response, 'cfa-replace', 'Members only.' );
			$this->assertShared( $response );
		} finally {
			self::wp( "rewrite structure '/%postname%/'" );
		}
	}

	public function test_the_page_stays_gated_html_and_varies_by_accept(): void {
		$response = self::request( '/cfa-replace/' );
		$this->assertStringStartsWith( 'text/html', $response['content-type'] );
		$this->assertTrue( str_contains( $response['body'], 'Members only.' ) );
		$this->assertAbsent( self::PROTECTED_TEXT, $response );
		$this->assertMatchesRegularExpression( '/\bAccept\b(?!-)/', $response['vary'] );
	}
}
