<?php
/**
 * Template Name: Full Width
 * Description: A full-width page without a sidebar.
 *
 * @package KoperasiKita
 */

get_header();
?>

<div class="kk-shell kk-page-fullwidth">
	<div class="kk-content-area">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part( 'template-parts/content/breadcrumb' );
			$font_size = \KoperasiKita\Features\ArticleFontSize::currentSize();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'kk-page-article' ); ?> style="--article-font-size: <?php echo esc_attr( (string) $font_size ); ?>px">
				<header class="kk-page-header">
					<?php the_title( '<h1 class="kk-page-title">', '</h1>' ); ?>
					<?php \KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-title', 'page' ); ?>
				</header>

				<?php
				// Pages have no meta line, so the below-meta slot
				// sits right after the header, like on posts.
				\KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-meta', 'page' );
				?>

				<?php if ( has_post_thumbnail() ) : ?>
					<figure class="kk-page-featured">
						<?php the_post_thumbnail( 'large', array_merge( array( 'alt' => \KoperasiKita\Images\FeaturedImage::alt( get_the_ID() ), 'sizes' => '(max-width: 1023px) 100vw, 1200px' ), \KoperasiKita\Images\FeaturedImage::noLazyAttrs() ) ); ?>
					</figure>
				<?php endif; ?>

				<?php
				// The slot is a code location, not an image: it
				// renders even when the page has no featured image.
				\KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-feature-image', 'page' );
				?>

				<div class="kk-entry-content">
					<?php the_content(); ?>
				</div>
			</article>
			<?php \KoperasiKita\Features\AuthorBox::renderFor( (int) get_the_author_meta( 'ID' ), 'below-article', 'page' ); ?>
			<?php
			if ( \KK\ThemeMod::get( 'kk_comments_enabled', true ) && ( comments_open() || get_comments_number() ) ) {
				comments_template();
			}
		endwhile;
		?>
	</div>
</div>

<?php
get_footer();
