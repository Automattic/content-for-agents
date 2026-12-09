<?php
/**
 * Gates that work on one block, the stored text or the query stay in effect.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\E2E;

class HiddenContentTest extends SiteTestCase {
	private static string $member;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::$member = self::sign_in( 'member' );
	}

	public function gates(): array {
		$message = 'Join to watch https://example.org/video';
		return array(
			'block-replace'   => array( 'block-replace', "$message\n\n$message", "EXECUTED\n\nhttps://example.org/video\n\n_Video caption._" ),
			'caption'         => array( 'caption', 'https://example.org/video', "https://example.org/video\n\n_Video caption._" ),
			'pages'           => array( 'pages', 'Teaser.', "Teaser.\n\nProtected body." ),
			'split-pattern'   => array( 'split-pattern', 'Members only.', 'Protected body.' ),
			'shortcode-later' => array( 'shortcode-later', 'Members only.', 'Protected body.' ),
		);
	}

	/** @dataProvider gates */
	public function test_each_gate_applies( string $name, string $teaser, string $whole ): void {
		$this->assertMarkdown( self::request( "/cfa-$name/markdown" ), "cfa-$name", $teaser );
		$this->assertMarkdown( self::request( "/cfa-$name/markdown", self::$member ), "cfa-$name", $whole );
	}

	public function test_a_post_hidden_from_the_query_is_not_found_without_a_redirect(): void {
		foreach ( array( 'path', 'query', 'accept' ) as $route ) {
			$response = self::visit( $route, 'cfa-hidden' );
			$this->assertSame( 404, $response['status'] );
			$this->assertSame( '', $response['location'] );
			$this->assertAbsent( '/Protected body/', $response );
		}
		$this->assertMarkdown( self::request( '/cfa-hidden/markdown', self::$member ), 'cfa-hidden', 'Protected body.' );
	}

	public function test_registrations_naming_missing_functions_do_not_stop_markdown(): void {
		$this->assertMarkdown( self::request( '/cfa-broken-registration/markdown' ), 'cfa-broken-registration', 'Protected body.' );
	}

	public function test_a_read_more_link_adds_no_html_to_the_description(): void {
		$response = self::request( '/cfa-read-more/markdown' );
		$this->assertStringContainsString( '"description": "' . self::words( 55 ) . ' Read more"', $response['body'] );
	}

	public function test_a_crashing_block_filter_omits_its_block_and_nothing_is_cached(): void {
		$response = self::request( '/cfa-broken-block/markdown' );
		$this->assertMarkdown( $response, 'cfa-broken-block', 'Protected body.' );
		$this->assertPrivate( $response );
	}

	public function test_a_preview_of_a_gated_post_matches_its_page_preview(): void {
		$post = array(
			'title'   => 'cfa-gated-preview',
			'content' => '<!-- wp:paragraph --><p>Autosaved text.</p><!-- /wp:paragraph -->',
		);

		// The author has not paid, so the gate applies to their own preview.
		$writer = self::sign_in( 'writer' );
		$link   = self::autosave( $writer, self::$ids['gated-preview'], $post );
		$page   = self::request( $link, $writer );
		$this->assertTrue( str_contains( $page['body'], 'Members only.' ) );
		$this->assertAbsent( '/Autosaved text/', $page );
		$gated = self::request( "$link&markdown=true", $writer );
		$this->assertMarkdown( $gated, 'cfa-gated-preview', 'Members only.' );
		$this->assertAbsent( '/Autosaved text/', $gated );
		$this->assertPrivate( $gated );

		$admin = self::sign_in( 'admin' );
		$link  = self::autosave( $admin, self::$ids['gated-preview'], $post );
		$this->assertMarkdown( self::request( "$link&markdown=true", $admin ), 'cfa-gated-preview', 'Autosaved text.' );
	}
}
