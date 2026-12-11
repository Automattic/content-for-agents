<?php

/**
 * Content-Signal integration tests.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\Integration;

use Content_For_Agents\Loader;
use Content_For_Agents\Markdown_Response;
use Content_For_Agents\Robots_Txt;

/**
 * Covers site-wide Content-Signal overrides shared by Markdown and robots.txt.
 */
class ContentSignalTest extends \WP_UnitTestCase {
	/** The default grants search and agent input but says nothing about training. */
	public function test_default_signal_omits_ai_train(): void {
		$this->assertSame( 'search=yes, ai-input=yes', Markdown_Response::get_content_signal_header() );
	}

	/** A failed signal filter falls back to the default rather than dropping the signal. */
	public function test_failed_signal_filter_keeps_default(): void {
		$filters = array(
			'exception' => static function (): void {
				throw new \RuntimeException( 'Signal override failed' );
			},
			'WP_Error'  => static fn() => new \WP_Error( 'signal_failed', 'Signal override failed' ),
			'non-array' => static fn() => 'ai-train=yes',
		);
		foreach ( $filters as $failure => $filter ) {
			add_filter( 'content_for_agents_content_signal_values', $filter );
			try {
				$this->assertSame( 'search=yes, ai-input=yes', Markdown_Response::get_content_signal_header(), $failure );
			} finally {
				remove_filter( 'content_for_agents_content_signal_values', $filter );
			}
		}
	}

	/**
	 * A code-level filter receives the defaults and sets the values in both output paths.
	 */
	public function test_filter_sets_signal_for_markdown_and_robots(): void {
		$received = null;
		$override = static function ( $values ) use ( &$received ): array {
			$received = $values;
			return array(
				'ai-train' => 'no',
				'search'   => $values['search'],
				'ai-input' => true,
			);
		};
		add_filter( 'content_for_agents_content_signal_values', $override );
		try {
			$this->assertSame( 'ai-train=no, search=yes, ai-input=yes', Markdown_Response::get_content_signal_header() );
			$this->assertSame(
				array(
					'search'   => 'yes',
					'ai-input' => 'yes',
				),
				$received
			);

			$robots = new Robots_Txt( new Loader() );
			$this->assertSame(
				"User-agent: *\nContent-Signal: ai-train=no, search=yes, ai-input=yes\nDisallow:\n",
				$robots->add_content_signal_directive( "User-agent: *\nDisallow:\n", 1 )
			);
		} finally {
			remove_filter( 'content_for_agents_content_signal_values', $override );
		}
	}

	/**
	 * An empty override omits Content-Signal from both output paths.
	 */
	public function test_empty_filter_value_omits_signal(): void {
		$override = static function (): array {
			return array();
		};
		add_filter( 'content_for_agents_content_signal_values', $override );
		try {
			$this->assertSame( '', Markdown_Response::get_content_signal_header() );
			$robots = new Robots_Txt( new Loader() );
			$this->assertSame(
				"User-agent: *\nDisallow:\n",
				$robots->add_content_signal_directive( "User-agent: *\nDisallow:\n", 1 )
			);
		} finally {
			remove_filter( 'content_for_agents_content_signal_values', $override );
		}
	}
}
