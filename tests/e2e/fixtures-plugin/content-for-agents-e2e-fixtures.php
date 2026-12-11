<?php
/**
 * Plugin Name: Content for Agents end-to-end fixtures
 *
 * Small plugins for the end-to-end tests, copying how real ones restrict and render content.
 *
 * Each post chooses its behavior with the "cfa_gate" meta. Gates affect everyone
 * without a paid membership, including signed-in readers.
 *
 * @package Content_For_Agents
 */

namespace Content_For_Agents\Tests\E2e;

use Content_For_Agents\Block_Markdown_Registry;
use Content_For_Agents\HTML_To_Markdown_Converter;

/**
 * Behavior chosen by a post.
 *
 * @param int $post_id Post ID.
 */
function mode( int $post_id ): string {
	return (string) get_post_meta( $post_id, 'cfa_gate', true );
}

/**
 * Whether the visitor paid. Like real plugins, editors get through too.
 */
function is_member(): bool {
	return current_user_can( 'edit_others_posts' ) || (bool) get_user_meta( get_current_user_id(), 'cfa_member', true );
}

/**
 * Add a content filter for posts using one of the given behaviors.
 *
 * @param string[] $modes     Behaviors.
 * @param int      $priority  Filter priority.
 * @param callable $gate      Receives and returns the content.
 * @param bool     $everyone  Whether members are affected too.
 */
function content_filter( array $modes, int $priority, callable $gate, bool $everyone = false ): void {
	add_filter(
		'the_content',
		static function ( string $content ) use ( $modes, $gate, $everyone ): string {
			$applies = in_array( mode( (int) get_the_ID() ), $modes, true ) && ( $everyone || ! is_member() );
			return $applies ? $gate( $content ) : $content;
		},
		$priority
	);
}

$content_for_agents_replace = static fn(): string => '<p>Members only.</p>';
$content_for_agents_broken  = static function (): string {
	throw new \RuntimeException( 'broken filter' );
};

content_filter( array( 'replace-early' ), 5, $content_for_agents_replace );
content_filter( array( 'cut' ), 8, static fn( string $content ): string => (string) strstr( $content, '<!-- wp:cfa-test/paywall /-->', true ) . '<p>Members only.</p>' );
content_filter( array( 'replace', 'broken-before', 'broken-after', 'supplied', 'manual-excerpt' ), 10, $content_for_agents_replace );
content_filter( array( 'trim' ), 100, static fn( string $content ): string => (string) strstr( $content, '</p>', true ) . '</p>' );
content_filter( array( 'trim-inside-block' ), 100, static fn( string $content ): string => (string) strstr( $content, 'Hidden line.', true ) );
content_filter( array( 'trim-pattern' ), 100, static fn( string $content ): string => (string) strstr( $content, 'Pattern text.', true ) );
content_filter( array( 'broken-before' ), 4, $content_for_agents_broken, true );
content_filter( array( 'broken-after' ), 20, $content_for_agents_broken, true );

// A gate that switches itself off while WordPress builds an excerpt.
$content_for_agents_excerpt_gate = static function ( string $content ): string {
	return 'excerpt-escape' === mode( (int) get_the_ID() ) && ! is_member() ? '<p>Members only.</p>' : $content;
};
add_filter( 'the_content', $content_for_agents_excerpt_gate, 5 );
add_filter(
	'get_the_excerpt',
	static function ( $excerpt ) use ( $content_for_agents_excerpt_gate ) {
		remove_filter( 'the_content', $content_for_agents_excerpt_gate, 5 );
		return $excerpt;
	},
	1
);
add_filter(
	'get_the_excerpt',
	static function ( $excerpt ) use ( $content_for_agents_excerpt_gate ) {
		add_filter( 'the_content', $content_for_agents_excerpt_gate, 5 );
		return $excerpt;
	},
	100
);

// Redirect gates commonly run on template_redirect. This one asks to run last
// and registers after the plugin.
add_action(
	'init',
	static function (): void {
		add_action(
			'template_redirect',
			static function (): void {
				if ( is_singular() && ! is_member() && 'redirect' === mode( (int) get_queried_object_id() ) ) {
					wp_safe_redirect( home_url( '/join/' ) );
					exit;
				}
			},
			PHP_INT_MAX
		);
	}
);

// Redirect managers retire a URL by its path with an error status and their own
// template, leaving the query on the post. Some paywalls answer with a 403 and
// leave the post's template in place.
add_action(
	'wp',
	static function (): void {
		$path   = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$status = array(
			'gone'      => 410,
			'forbidden' => 403,
		)[ mode( (int) get_queried_object_id() ) ] ?? 0;
		if ( ! $status || ! is_singular()
			|| trailingslashit( (string) $path ) !== trailingslashit( (string) wp_parse_url( (string) get_permalink(), PHP_URL_PATH ) ) ) {
			return;
		}
		status_header( $status );
		if ( 410 === $status ) {
			add_filter( 'template_include', static fn() => get_query_template( '404' ) );
		}
	},
	11
);

// Themes often send any other path for a post to its permalink, keeping the query.
// The "form" query chooses how this theme spells the permalink.
add_action(
	'template_redirect',
	static function (): void {
		if ( ! is_singular() || 'canonical' !== mode( (int) get_queried_object_id() ) ) {
			return;
		}
		$uri       = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$permalink = (string) get_permalink( get_queried_object_id() );
		if ( trailingslashit( (string) wp_parse_url( $permalink, PHP_URL_PATH ) ) === trailingslashit( $uri['path'] ?? '' ) ) {
			return;
		}
		$form   = is_string( $_GET['form'] ?? null ) ? $_GET['form'] : ''; // phpcs:ignore WordPress.Security
		$target = array(
			'relative' => wp_make_link_relative( $permalink ),
			'https'    => set_url_scheme( $permalink, 'https' ),
		)[ $form ] ?? $permalink;
		wp_safe_redirect( $target . ( empty( $uri['query'] ) ? '' : '?' . $uri['query'] ), 301 );
		exit;
	}
);

add_filter(
	'content_for_agents_pre_markdown',
	static fn( $markdown, $post ) => 'supplied' === mode( $post->ID ) ? 'Supplied.' : $markdown,
	10,
	2
);

// Some sites register callbacks only once a conversion starts, from pre_markdown.
add_filter(
	'content_for_agents_pre_markdown',
	static function ( $markdown, $post ) {
		if ( 'late-callback' === mode( $post->ID ) ) {
			Block_Markdown_Registry::register( 'cfa-test/late', static fn(): string => 'CB-LATE' );
		}
		return $markdown;
	},
	10,
	2
);

add_shortcode( 'cfa_secret', static fn(): string => 'EXECUTED' );

/**
 * Register the test blocks.
 */
function register_blocks(): void {
	$html = static fn( string $output ): array => array( 'render_callback' => static fn(): string => $output );

	register_block_type( 'cfa-test/note', $html( '<p>Page version.</p>' ) );
	register_block_type( 'cfa-test/lines', $html( '<p>Page version.</p>' ) );
	register_block_type( 'cfa-test/data', $html( '' ) );
	register_block_type( 'cfa-test/long', $html( '<div><p>Shown line.</p><p>Hidden line.</p></div>' ) );
	register_block_type( 'cfa-test/self', $html( '<p>Rendered once.</p>' ) );
	register_block_type( 'cfa-test/late', $html( '<p>Page version.</p>' ) );
	register_block_type( 'cfa-test/other', $html( '<p>Other post HTML.</p>' ) );
	register_block_type(
		'cfa-test/members',
		array( 'render_callback' => static fn( $attributes, $content ): string => is_member() ? $content : '<p>Join.</p>' )
	);
}
add_action( 'init', __NAMESPACE__ . '\\register_blocks' );

// A post type that supports Markdown but is not publicly viewable.
add_action(
	'init',
	static function (): void {
		register_post_type(
			'cfa_internal',
			array(
				'public'   => false,
				'supports' => array( 'title', 'editor', 'content-for-agents' ),
			)
		);
	}
);

add_action(
	'content_for_agents_register_block_callbacks',
	static function (): void {
		$markdown = array(
			'cfa-test/note'  => 'CB-PROTECTED',
			'cfa-test/lines' => "CB one\nCB two | pipe",
			'cfa-test/data'  => 'CB-DATA',
			'cfa-test/long'  => 'CB-FULL',
			'cfa-test/other' => 'CB-OTHER',
			'cfa-test/tag'   => '',
		);
		foreach ( $markdown as $name => $output ) {
			Block_Markdown_Registry::register( $name, static fn(): string => $output );
		}
		// A callback that renders its own block. A second call would recurse forever.
		Block_Markdown_Registry::register(
			'cfa-test/self',
			static function ( array $block ): string {
				static $calls = 0;
				return ++$calls > 1 ? 'RECURSED' : ( new HTML_To_Markdown_Converter() )->convert( render_block( $block ) );
			}
		);
	}
);

// Block visibility plugins replace a whole block, here with a message naming the address.
add_filter(
	'render_block',
	static function ( $html, $block ) {
		$gated = in_array( $block['blockName'], array( 'core/shortcode', 'core/embed' ), true )
			&& 'block-replace' === mode( (int) get_the_ID() ) && ! is_member();
		return $gated ? '<p>Join to watch https://example.org/video</p>' : $html;
	},
	10,
	2
);

// Or hide part of a block, only in the main loop.
add_filter(
	'render_block_core/embed',
	static function ( $html ) {
		$gated = in_the_loop() && 'caption' === mode( (int) get_the_ID() ) && ! is_member();
		return $gated ? preg_replace( '~<figcaption.*</figcaption>~s', '', $html ) : $html;
	}
);

// A paywall that shortens the pages WordPress splits a post into.
add_filter(
	'content_pagination',
	static function ( $pages, $post ) {
		return in_the_loop() && 'pages' === mode( $post->ID ) && ! is_member() ? array( '<p>Teaser.</p>' ) : $pages;
	},
	10,
	2
);

// A paywall that rewrites a Shortcode block's text after WordPress has rendered it.
content_filter( array( 'shortcode-later' ), 20, static fn( string $content ): string => str_replace( 'Protected body.', 'Members only.', $content ) );

// A block filter that crashes on one block.
add_filter(
	'render_block_core/heading',
	static function ( $html ) {
		if ( 'broken-block' === mode( (int) get_the_ID() ) ) {
			throw new \RuntimeException( 'broken block filter' );
		}
		return $html;
	}
);

add_shortcode( 'cfagate', static fn( $attributes, $content ): string => is_member() ? do_shortcode( $content ) : '<p>Members only.</p>' );

// A plugin that hides a post from the query altogether.
add_filter(
	'the_posts',
	static function ( $posts, $query ) {
		$hidden = $query->is_main_query() && isset( $posts[0] ) && 'hidden' === mode( $posts[0]->ID ) && ! is_member();
		return $hidden ? array() : $posts;
	},
	10,
	2
);

// WordPress accepts names of functions that do not exist.
add_action(
	'wp',
	static function (): void {
		if ( is_singular() && 'broken-registration' === mode( (int) get_queried_object_id() ) ) {
			add_shortcode( 'cfa_missing', 'cfa_no_such_function' );
			add_filter( 'render_block_cfa-test/absent', 'cfa_no_such_function' );
		}
	}
);

// Themes often end excerpts with a link.
add_filter(
	'excerpt_more',
	static fn( $more ) => 'read-more' === mode( (int) get_the_ID() ) ? ' <a href="https://example.org/more">Read more</a>' : $more,
	100
);
