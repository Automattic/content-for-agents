<?php
/**
 * Create the posts and accounts the end-to-end tests use. Run with `wp eval-file`.
 *
 * @package Content_For_Agents
 */

global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$wp_rewrite->flush_rules(); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.flush_rules_flush_rules -- Local test site setup.

$content_for_agents_p     = static fn( string $text ): string => "<!-- wp:paragraph --><p>$text</p><!-- /wp:paragraph -->";
$content_for_agents_gated = $content_for_agents_p( 'Free intro.' ) . '<!-- wp:cfa-test/paywall /-->'
	. $content_for_agents_p( 'Protected body.' ) . '<!-- wp:cfa-test/note /-->';
$content_for_agents_body  = $content_for_agents_p( 'Protected body.' );
$content_for_agents_lines = '<!-- wp:cfa-test/lines /-->';
$content_for_agents_words = implode( ' ', array_map( static fn( int $number ): string => "word$number", range( 1, 60 ) ) );

/**
 * Create or replace a post.
 *
 * @param string $slug    Slug, also the title.
 * @param string $content Content.
 * @param string $mode    Fixture behavior.
 * @param string $type    Post type.
 * @param array  $fields  Other post fields.
 */
function content_for_agents_seed( string $slug, string $content, string $mode = '', string $type = 'post', array $fields = array() ): int {
	return wp_insert_post(
		wp_slash(
			$fields + array(
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_content' => $content,
				'meta_input'   => array(
					'cfa_gate' => $mode,
					'cfa_e2e'  => 1,
				),
			)
		)
	);
}

// A stopped run can leave the front page test's setting behind.
update_option( 'show_on_front', 'posts' );
update_option( 'page_for_posts', 0 );

// Remove only what an earlier run created, so reruns get the same slugs.
foreach ( get_posts(
	array(
		'post_type'   => array( 'post', 'page', 'wp_block', 'cfa_internal' ),
		'post_status' => array( 'publish', 'draft', 'private' ),
		'meta_key'    => 'cfa_e2e', // phpcs:ignore WordPress.DB.SlowDBQuery -- Local test site setup.
		'numberposts' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging -- A local test site; all of them must go.
		'fields'      => 'ids',
	)
) as $content_for_agents_old ) {
	wp_delete_post( $content_for_agents_old, true );
}

// Disposable local accounts, like wp-env's administrator. Only "member" has paid.
foreach ( array( 'reader', 'member' ) as $content_for_agents_login ) {
	$content_for_agents_user = username_exists( $content_for_agents_login );
	if ( ! $content_for_agents_user ) {
		$content_for_agents_user = wp_create_user( $content_for_agents_login, 'password', "$content_for_agents_login@example.org" );
	}
	if ( 'member' === $content_for_agents_login ) {
		update_user_meta( $content_for_agents_user, 'cfa_member', 1 );
	}
}

$content_for_agents_ids = array();
foreach ( array( 'replace-early', 'cut', 'replace', 'trim' ) as $content_for_agents_mode ) {
	$content_for_agents_ids[ $content_for_agents_mode ] = content_for_agents_seed( "cfa-$content_for_agents_mode", $content_for_agents_gated, $content_for_agents_mode );
}
foreach ( array( 'broken-before', 'broken-after', 'redirect', 'canonical', 'gone', 'forbidden', 'excerpt-escape', 'supplied' ) as $content_for_agents_mode ) {
	content_for_agents_seed( "cfa-$content_for_agents_mode", $content_for_agents_body, $content_for_agents_mode );
}

content_for_agents_seed( 'markdown', $content_for_agents_body, 'canonical' );
content_for_agents_seed( 'cfa-trim-inside-block', '<!-- wp:cfa-test/long /-->', 'trim-inside-block' );
content_for_agents_seed( 'cfa-wrapper', '<!-- wp:cfa-test/members --><!-- wp:cfa-test/note /--><!-- /wp:cfa-test/members -->' );
content_for_agents_seed( 'cfa-data', '<!-- wp:cfa-test/data /-->' );
content_for_agents_seed( 'cfa-quote', '<!-- wp:quote --><blockquote class="wp-block-quote">' . $content_for_agents_lines . '</blockquote><!-- /wp:quote -->' );
content_for_agents_seed( 'cfa-list', '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Item' . $content_for_agents_lines . '</li><!-- /wp:list-item --></ul><!-- /wp:list -->' );
content_for_agents_seed( 'cfa-table', '<!-- wp:group --><table><tr><td>cell</td><td>' . $content_for_agents_lines . '</td></tr></table><!-- /wp:group -->' );
content_for_agents_seed( 'cfa-self', '<!-- wp:cfa-test/self /-->' );
content_for_agents_seed( 'cfa-loop-source', '<!-- wp:cfa-test/other /-->', '', 'post', array( 'post_title' => 'loopsourcemarker' ) );
content_for_agents_seed(
	'cfa-loop',
	'<!-- wp:query {"query":{"perPage":1,"postType":"post","search":"loopsourcemarker","inherit":false}} --><div class="wp-block-query">'
		. '<!-- wp:post-template --><!-- wp:post-content /--><!-- /wp:post-template --></div><!-- /wp:query -->',
	'',
	'post',
	// The query's search also matches this post, so keep it older than the post it should list.
	array( 'post_date' => '2000-01-01 00:00:00' )
);
content_for_agents_seed( 'cfa-shortcode', $content_for_agents_p( '[[cfa_secret]]' ) );
content_for_agents_seed( 'cfa-classic', "First.\n\nSecond." );
content_for_agents_seed( 'cfa-mixed', "Loose text.\n\n" . $content_for_agents_p( 'A block.' ) );
content_for_agents_seed(
	'cfa-heading',
	'<!-- wp:heading --><h2 class="wp-block-heading">Opening heading</h2><!-- /wp:heading -->' . $content_for_agents_p( $content_for_agents_words )
);
$content_for_agents_pattern = content_for_agents_seed( 'cfa-pattern-source', $content_for_agents_p( 'Pattern text.' ) . '<!-- wp:cfa-test/note /-->', '', 'wp_block' );
content_for_agents_seed( 'cfa-pattern', $content_for_agents_p( 'Free intro.' ) . '<!-- wp:block {"ref":' . $content_for_agents_pattern . '} /-->', 'trim-pattern' );

content_for_agents_seed( 'cfa-late-callback', '<!-- wp:cfa-test/late /-->', 'late-callback' );
content_for_agents_seed( 'cfa-manual-excerpt', $content_for_agents_body, 'manual-excerpt', 'post', array( 'post_excerpt' => 'Hand-written summary.' ) );
content_for_agents_seed( 'cfa-open', $content_for_agents_p( 'Open body.' ) );

// Gates on one block, the stored text or the query.
$content_for_agents_embed = '<!-- wp:embed {"url":"https://example.org/video"} --><figure class="wp-block-embed"><div class="wp-block-embed__wrapper">'
	. "\nhttps://example.org/video\n" . '</div><figcaption class="wp-element-caption">Video caption.</figcaption></figure><!-- /wp:embed -->';
content_for_agents_seed( 'cfa-block-replace', '<!-- wp:shortcode -->[cfa_secret]<!-- /wp:shortcode -->' . $content_for_agents_embed, 'block-replace' );
content_for_agents_seed( 'cfa-caption', $content_for_agents_embed, 'caption' );
content_for_agents_seed( 'cfa-pages', '<p>Teaser.</p><!--nextpage--><p>Protected body.</p>', 'pages' );
$content_for_agents_split = content_for_agents_seed(
	'cfa-split-source',
	'<!-- wp:cfa-test/tag -->[cfagate]<!-- /wp:cfa-test/tag -->' . $content_for_agents_body . '<!-- wp:cfa-test/tag -->[/cfagate]<!-- /wp:cfa-test/tag -->',
	'',
	'wp_block'
);
content_for_agents_seed( 'cfa-split-pattern', '<!-- wp:block {"ref":' . $content_for_agents_split . '} /-->' );
content_for_agents_seed( 'cfa-shortcode-later', '<!-- wp:shortcode -->Protected body.<!-- /wp:shortcode -->', 'shortcode-later' );
content_for_agents_seed( 'cfa-broken-block', '<!-- wp:heading --><h2 class="wp-block-heading">Broken heading.</h2><!-- /wp:heading -->' . $content_for_agents_body, 'broken-block' );
content_for_agents_seed( 'cfa-hidden', $content_for_agents_body, 'hidden' );
content_for_agents_seed( 'cfa-broken-registration', $content_for_agents_body, 'broken-registration' );
content_for_agents_seed(
	'cfa-hidden-description',
	'<!-- wp:paragraph --><p hidden>HIDDENDESC</p><!-- /wp:paragraph -->'
		. '<!-- wp:cfa-test/tag --><p>SUPPRESSEDDESC</p><!-- /wp:cfa-test/tag -->'
		. $content_for_agents_p( 'Shown description.' )
);
content_for_agents_seed( 'cfa-markup-title', $content_for_agents_p( 'Title body.' ), '', 'post', array( 'post_title' => 'Use &lt;script&gt; tags' ) );
content_for_agents_seed( 'cfa-read-more', $content_for_agents_p( $content_for_agents_words ), 'read-more' );

// Access rules.
$content_for_agents_secret = $content_for_agents_p( 'Restricted text.' );
foreach ( array( 'draft', 'private' ) as $content_for_agents_status ) {
	$content_for_agents_ids[ $content_for_agents_status ] = content_for_agents_seed( "cfa-$content_for_agents_status", $content_for_agents_secret, '', 'post', array( 'post_status' => $content_for_agents_status ) );
}
content_for_agents_seed( 'cfa-password', $content_for_agents_secret, '', 'post', array( 'post_password' => 'open-sesame' ) );
$content_for_agents_ids['internal']  = content_for_agents_seed( 'cfa-internal', $content_for_agents_secret, '', 'cfa_internal' );
$content_for_agents_ids['previewed'] = content_for_agents_seed( 'cfa-previewed', $content_for_agents_p( 'Published text.' ) );
$content_for_agents_ids['front']     = content_for_agents_seed( 'cfa-front', $content_for_agents_p( 'Front page text.' ), '', 'page' );
$content_for_agents_ids['blog']      = content_for_agents_seed( 'cfa-blog', $content_for_agents_p( 'Blog page text.' ), '', 'page' );
$content_for_agents_parent           = content_for_agents_seed( 'cfa-parent', $content_for_agents_p( 'Parent text.' ), '', 'page' );
content_for_agents_seed( 'cfa-child', $content_for_agents_p( 'Child text.' ), '', 'page', array( 'post_parent' => $content_for_agents_parent ) );
$content_for_agents_owner = content_for_agents_seed( 'cfa-owner', $content_for_agents_p( 'Owner text.' ), '', 'page' );
content_for_agents_seed( 'markdown', $content_for_agents_p( 'Page named markdown.' ), '', 'page', array( 'post_parent' => $content_for_agents_owner ) );

// An author can preview their own post without having paid.
$content_for_agents_writer = username_exists( 'writer' );
if ( ! $content_for_agents_writer ) {
	$content_for_agents_writer = wp_insert_user(
		array(
			'user_login' => 'writer',
			'user_pass'  => 'password',
			'user_email' => 'writer@example.org',
			'role'       => 'author',
		)
	);
}
$content_for_agents_ids['gated-preview'] = content_for_agents_seed( 'cfa-gated-preview', $content_for_agents_body, 'replace', 'post', array( 'post_author' => $content_for_agents_writer ) );

echo 'SEEDED ' . wp_json_encode( $content_for_agents_ids ) . "\n";
