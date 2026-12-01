<?php
/**
 * Full single article: title, meta, featured image, content, tags and share.
 *
 * The author box lives in single.php so the Customizer can toggle it.
 *
 * @package KoperasiKita
 */

$thumb_url = \KoperasiKita\Images\FeaturedImage::url( get_the_ID(), 'large' );
$thumb_img  = '';
if ( has_post_thumbnail() ) {
	// WordPress standard output: srcset, sizes, width, height and
	// loading from core; the alt is the attachment's own ALT, or
	// the post title when Auto Resolve ALT is on (empty when off),
	// eager above the fold (the theme's image filter leaves an
	// explicit eager alone), and the exclusion markers keep JS
	// lazy-loaders from deferring it anyway.
	$thumb_img = (string) wp_get_attachment_image( get_post_thumbnail_id(), 'large', false, array_merge( array( 'alt' => \KoperasiKita\Images\FeaturedImage::alt( get_the_ID() ), 'sizes' => '(max-width: 1023px) 100vw, 840px' ), \KoperasiKita\Images\FeaturedImage::noLazyAttrs() ) );
} elseif ( $thumb_url ) {
	// No featured image: the default thumbnail / placeholder is a
	// decorative stand-in, so it keeps an empty alt.
	$thumb_img = \KoperasiKita\Images\FeaturedImage::placeholderImg( 'large', '(max-width: 1023px) 100vw, 840px', 'eager', false, true );
}
$font_size = \KoperasiKita\Features\ArticleFontSize::currentSize();
?>

<article id="post-<?php the_ID(); ?>" <?php post_class( 'kk-article' ); ?> style="--article-font-size: <?php echo esc_attr( (string) $font_size ); ?>px">
	<header class="kk-article-header">
		<?php
		$categories = get_the_category();
		if ( ! empty( $categories ) ) {
			?>
			<p class="kk-eyebrow"><a href="<?php echo esc_url( get_category_link( $categories[0] ) ); ?>"><?php echo esc_html( $categories[0]->name ); ?></a></p>
			<?php
		}
		?>
		<?php
		// The summary above the title: after the category eyebrow,
		// before the headline.
		\KoperasiKita\Features\Summary::renderFor( 'above-title' );
		?>
		<?php the_title( '<h1 class="kk-article-title">', '</h1>' ); ?>
		<?php
		// The author box below the title; the other positions
		// render further down or in single.php. It comes first in
		// the header, with the excerpt under it.
		\KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-title' );

		// The summary below the title, under the author box: plain
		// text, no box, before the meta.
		\KoperasiKita\Features\Summary::renderFor( 'below-title', true );

		// The summary below the title after the author bio: title,
		// bio, summary when the bio is also below the title, and
		// right below the title area when it is not. Plain text,
		// like the below-title summary.
		\KoperasiKita\Features\Summary::renderFor( 'below-title-after-bio', true );
		?>
		<p class="kk-article-meta">
			<span class="kk-article-author">
				<?php
				/* translators: %s: Author display name. */
				printf( esc_html__( 'By %s', 'koperasikita' ), esc_html( get_the_author() ) );
				?>
			</span>
			<span class="kk-meta-sep" aria-hidden="true">&middot;</span>
			<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() . ( \KK\ThemeMod::get( 'kk_single_show_time', false ) ? ' - ' . get_the_time() : '' ) ); ?></time>
			<?php if ( \KK\ThemeMod::get( 'kk_single_reading_time', true ) ) : ?>
				<span class="kk-meta-sep" aria-hidden="true">&middot;</span>
				<span class="kk-reading-time">
					<?php
					$word_count = str_word_count( wp_strip_all_tags( get_the_content() ) );
					/* translators: %d: Estimated reading time in minutes. */
					printf( esc_html__( '%d min read', 'koperasikita' ), (int) max( 1, ceil( $word_count / 200 ) ) );
					?>
				</span>
			<?php endif; ?>
			<?php if ( \KoperasiKita\Features\Comments::shouldShow( get_the_ID() ) ) : ?>
			<span class="kk-meta-sep" aria-hidden="true">&middot;</span>
			<a href="#comments">
				<?php
				/* translators: %s: Number of comments. */
				printf( esc_html__( '%s comments', 'koperasikita' ), esc_html( number_format_i18n( get_comments_number() ) ) );
				?>
			</a>
			<?php endif; ?>
		</p>

		<?php if ( \KoperasiKita\Features\Features::isEnabled( 'bookmarks' ) ) : ?>
			<button
				type="button"
				class="kk-bookmark-button kk-bookmark-button-article"
				data-kk-bookmark
				data-post-id="<?php echo esc_attr( get_the_ID() ); ?>"
				data-post-title="<?php echo esc_attr( get_the_title() ); ?>"
				data-post-url="<?php echo esc_url( get_the_permalink() ); ?>"
				data-post-excerpt="<?php echo esc_attr( get_the_excerpt() ); ?>"
				data-post-thumbnail="<?php echo esc_url( $thumb_url ); ?>"
				data-label-bookmark="<?php echo esc_attr__( 'Bookmark', 'koperasikita' ); ?>"
				data-label-bookmarked="<?php echo esc_attr__( 'Bookmarked', 'koperasikita' ); ?>"
				data-label-save="<?php echo esc_attr__( 'Save bookmark', 'koperasikita' ); ?>"
				data-label-remove="<?php echo esc_attr__( 'Remove bookmark', 'koperasikita' ); ?>"
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'Save bookmark', 'koperasikita' ); ?>"
			>
				<?php echo \KoperasiKita\Icons\Icon::svg( 'bookmark', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="kk-bookmark-label"><?php esc_html_e( 'Bookmark', 'koperasikita' ); ?></span>
			</button>
		<?php endif; ?>
	</header>

	<?php
	// The summary above the feature image: after the meta, before
	// the image. Single posts only - feeds, archives and cards
	// never see it.
	\KoperasiKita\Features\Summary::renderFor( 'above-feature-image' );

	// The author box below the meta: after the summary when one
	// shows, so the order is title, meta, summary, bio, image.
	\KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-meta' );
	?>

	<?php if ( $thumb_url && \KK\ThemeMod::get( 'kk_single_featured', true ) ) : ?>
		<figure class="kk-article-featured">
			<?php echo $thumb_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</figure>
	<?php endif; ?>

	<?php
	// The author box below the feature image. This slot is a code
	// location, not an image: it renders even when the post has no
	// featured image.
	\KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-feature-image' );
	?>

	<div class="kk-entry-content">
		<?php the_content(); ?>
	</div>

	<?php
	// The footer renders when there are tags to show or share buttons
	// to offer; previously it was tied to tags alone, so an untagged
	// post never showed its share buttons.
	$tags = get_the_tags();
	$show_share = (bool) \KK\ThemeMod::get( 'kk_single_show_share', true );
	if ( $tags || $show_share ) {
		?>
		<footer class="kk-article-footer">
			<?php if ( $tags ) : ?>
				<p class="kk-article-tags">
					<?php foreach ( $tags as $tag ) : ?>
						<a class="kk-tag" href="<?php echo esc_url( get_tag_link( $tag ) ); ?>"><?php echo esc_html( $tag->name ); ?></a>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>

			<?php if ( $show_share ) : ?>
				<div class="kk-share" aria-label="<?php esc_attr_e( 'Share this article', 'koperasikita' ); ?>">
					<span class="kk-share-label"><?php esc_html_e( 'Share', 'koperasikita' ); ?></span>
					<a class="kk-share-link" href="<?php echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( get_the_permalink() ) ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on Facebook', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'facebook', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<a class="kk-share-link" href="<?php echo esc_url( 'https://twitter.com/intent/tweet?url=' . rawurlencode( get_the_permalink() ) . '&text=' . rawurlencode( get_the_title() ) ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on X', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'x-social', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<a class="kk-share-link" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( get_the_title() . ' ' . get_the_permalink() ) ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on WhatsApp', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'whatsapp', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<a class="kk-share-link" href="<?php echo esc_url( 'https://t.me/share/url?url=' . rawurlencode( get_the_permalink() ) . '&text=' . rawurlencode( get_the_title() ) ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on Telegram', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'send', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<a class="kk-share-link" href="<?php echo esc_url( 'mailto:?subject=' . rawurlencode( get_the_title() ) . '&body=' . rawurlencode( get_the_permalink() ) ); ?>" aria-label="<?php esc_attr_e( 'Share by email', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'mail', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<button type="button" class="kk-share-link kk-share-copy" data-share-url="<?php echo esc_url( get_the_permalink() ); ?>" data-copy-success="<?php esc_attr_e( 'Link copied', 'koperasikita' ); ?>" data-copy-error="<?php esc_attr_e( 'The link could not be copied.', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'link', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="kk-share-copy-text"><?php esc_html_e( 'Copy link', 'koperasikita' ); ?></span></button>
					<button type="button" class="kk-share-link kk-share-action kk-share-native" data-share-title="<?php echo esc_attr( get_the_title() ); ?>" data-share-url="<?php echo esc_url( get_the_permalink() ); ?>" aria-label="<?php esc_attr_e( 'Share', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'share', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="kk-share-copy-text"><?php esc_html_e( 'Share', 'koperasikita' ); ?></span></button>
					<button type="button" class="kk-share-link kk-share-action kk-share-print" aria-label="<?php esc_attr_e( 'Print', 'koperasikita' ); ?>"><?php echo \KoperasiKita\Icons\Icon::svg( 'printer', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="kk-share-copy-text"><?php esc_html_e( 'Print', 'koperasikita' ); ?></span></button>
					<span class="kk-share-status" aria-live="polite"></span>
				</div>
			<?php endif; ?>
		</footer>
		<?php
	}
	?>

	<?php
	// The summary after the article: a closing standfirst at the
	// bottom. When the author box is also below the article, the
	// order is content, summary, author box.
	\KoperasiKita\Features\Summary::renderFor( 'after-article' );
	?>
</article>
