<?php
/**
 * Conversion of ordinary content and block callbacks, over HTTP.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\E2E;

class ConversionTest extends SiteTestCase {
	/**
	 * @testWith ["data", "CB-DATA"]
	 *           ["late-callback", "CB-LATE"]
	 *           ["self", "Rendered once."]
	 *           ["loop", "- Other post HTML."]
	 *           ["shortcode", "\\[cfa\\_secret\\]"]
	 *           ["classic", "First.\n\nSecond."]
	 *           ["mixed", "Loose text.\n\nA block."]
	 *           ["supplied", "Supplied."]
	 */
	public function test_output_is_exact( string $slug, string $expected ): void {
		$this->assertMarkdown( self::request( "/cfa-$slug/markdown" ), "cfa-$slug", $expected );
	}

	/**
	 * @testWith ["quote", "> CB one\n> CB two | pipe"]
	 *           ["list", "- Item\n\n  CB one\n  CB two | pipe"]
	 *           ["table", "| cell | CB one<br>CB two \\| pipe |\n| --- | --- |"]
	 */
	public function test_callback_output_stays_in_its_container( string $name, string $expected ): void {
		$response = self::request( "/cfa-$name/markdown" );
		$this->assertSame( 200, $response['status'] );
		$this->assertStringEndsWith( "# cfa-$name\n\n$expected", rtrim( $response['body'] ) );
	}

	public function test_a_title_that_shows_a_tag_as_text_keeps_it(): void {
		$this->assertMarkdown( self::request( '/cfa-markup-title/markdown' ), 'Use \\<script\\> tags', 'Title body.' );
	}
}
