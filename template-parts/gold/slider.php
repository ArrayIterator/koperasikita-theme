<?php
/**
 * Gold slider: one slide per priced brand, auto-scrolling.
 *
 * The widget picks the layout: vertical carousel, horizontal
 * carousel, a full-width horizontal slider, or horizontal cards
 * (a sideways card per brand: initials mark, brand, price,
 * buyback + spread, and a change badge).
 *
 * Expects $args['brands'] as array<string, \KoperasiKita\Providers\MarketPrice>
 * keyed by brand slug. Brands without a saved snapshot price are never
 * passed in here - see Gold::brandPrices(). When the array is empty this
 * template renders an honest empty state and no slider markup at all, so
 * the frontend script has nothing to initialise.
 *
 * @package KoperasiKita
 */

use KoperasiKita\Features\Markets;
use KoperasiKita\Icons\Icon;

$brands = isset($args['brands']) && is_array($args['brands']) ? $args['brands'] : [];

// The widget passes these sanitized already; the lists are repeated
// here so a direct render with a bad value still falls back instead
// of printing an unknown style class.
$style = isset($args['style']) && in_array($args['style'], ['vertical-carousel', 'horizontal-carousel', 'slider-horizontal', 'card-horizontal'], true)
    ? $args['style']
    : 'vertical-carousel';
$colorStyle = isset($args['color_style']) && in_array($args['color_style'], ['auto', 'dark', 'light'], true)
    ? $args['color_style']
    : 'auto';
$autoplay = !isset($args['autoplay']) || (bool) $args['autoplay'];
$interval = isset($args['interval']) ? max(2, min(30, (int) $args['interval'])) : 5;
$itemsPerView = isset($args['items_per_view']) ? max(1, min(3, (int) $args['items_per_view'])) : 1;
$showDots = isset($args['show_dots']) ? (bool) $args['show_dots'] : false;

if ($brands === []) {
	?>
	<p class="kk-widget-empty"><?php esc_html_e('Gold prices are not available yet.', 'koperasikita'); ?></p>
	<?php
	return;
}

$single = count($brands) === 1;

$classes = 'kk-gold-slider kk-gold-slider--' . $style;

if ($colorStyle === 'dark') {
    $classes .= ' kk-gold-slider--dark';
} elseif ($colorStyle === 'light') {
    $classes .= ' kk-gold-slider--light';
}
?>
<div class="<?php echo esc_attr($classes); ?><?php echo $single ? ' is-single' : ''; ?>" data-kk-gold-slider data-style="<?php echo esc_attr($style); ?>" data-items-per-view="<?php echo esc_attr((string) $itemsPerView); ?>" data-interval="<?php echo esc_attr((string) ($interval * 1000)); ?>" data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>" data-kk-market-prices data-kk-market="gold" data-kk-provider="per-brand" data-kk-cache-ttl-minutes="<?php echo esc_attr((string) \KoperasiKita\Widgets\GoldWidget::CACHE_TTL_MINUTES); ?>">
	<?php /* Live refresh (gold-markets.ts): the container carries the markets hooks so the browser refreshes the prices in the background. No data-kk-client-api on purpose - the refresh goes through the backend endpoint, which warms the server transient on a cold cache; a direct client call would leave the transient cold and the next first paint stale. */ ?>
	<div class="kk-widget-scroll">
		<ul class="kk-gold-slides">
			<?php $index = 0; ?>
			<?php foreach ($brands as $slug => $price) : ?>
				<?php
				// Spread is the buyback gap as a share of the sell
				// price; only a buyback below the sell price has one.
				$spread = ($price->buyback !== null && $price->buyback > 0 && $price->price !== null && $price->buyback < $price->price)
					? ($price->price - $price->buyback) / $price->price * 100
					: null;
				?>
				<li class="kk-gold-slide<?php echo $index === 0 ? ' is-active' : ''; ?>" data-kk-gold-slide data-kk-symbol="<?php echo esc_attr((string) $slug); ?>"<?php echo $price->provider !== '' ? ' data-kk-provider="' . esc_attr($price->provider) . '" title="' . esc_attr(sprintf(__('Source: %s', 'koperasikita'), \KoperasiKita\Features\Gold::providerLabel($price->provider))) . '"' : ''; ?>>
					<?php if ($style === 'card-horizontal') : ?>
						<?php // The brand logo file, when one exists: the circle shows the logo image, and falls back to the initials mark. ?>
						<?php $logo_url = \KoperasiKita\Features\Gold::logo($slug); ?>
						<div class="kk-gold-card">
							<span class="kk-gold-logo" aria-hidden="true"><?php if ($logo_url !== '') : ?><img src="<?php echo esc_url($logo_url); ?>" alt="" width="36" height="36"><?php else : ?><?php echo esc_html(\KoperasiKita\Features\Gold::initials($price->label)); ?><?php endif; ?></span>
							<div class="kk-gold-card-main">
								<p class="kk-gold-brand"><?php echo esc_html($price->label); ?></p>
								<p class="kk-gold-price" data-kk-price><?php echo esc_html(Markets::formatPrice((float) $price->price, $price->currency)); ?></p>
								<?php if ($price->buyback !== null && $price->buyback > 0) : ?>
									<p class="kk-gold-buyback"><?php esc_html_e('Buyback', 'koperasikita'); ?> <span data-kk-buyback><?php echo esc_html(Markets::formatPrice($price->buyback, $price->currency)); ?></span><?php if ($spread !== null) : ?><span class="kk-gold-spread"><?php esc_html_e('Spread', 'koperasikita'); ?> <span data-kk-spread><?php echo esc_html(number_format($spread, 1, ',', '.') . '%'); ?></span></span><?php endif; ?></p>
								<?php endif; ?>
							</div>
							<span class="kk-market-change kk-gold-badge<?php echo $price->change !== null ? ($price->change >= 0 ? ' kk-market-change-up' : ' kk-market-change-down') : ''; ?>" data-kk-change><?php echo $price->change !== null ? esc_html(Markets::formatChange($price->change)) : ''; ?></span>
						</div>
					<?php else : ?>
						<p class="kk-gold-brand"><?php echo esc_html($price->label); ?></p>
						<p class="kk-gold-price" data-kk-price><?php echo esc_html(Markets::formatPrice((float) $price->price, $price->currency)); ?></p>
						<p class="kk-gold-meta">
							<span><?php esc_html_e('per gram', 'koperasikita'); ?></span>
							<span class="kk-market-change<?php echo $price->change !== null ? ($price->change >= 0 ? ' kk-market-change-up' : ' kk-market-change-down') : ''; ?>" data-kk-change><?php echo $price->change !== null ? esc_html(Markets::formatChange($price->change)) : ''; ?></span>
						</p>
					<?php endif; ?>
					<?php if ($price->updated > 0) : ?>
						<p class="kk-gold-updated">
							<?php
							/* translators: %s: date the price was last updated. */
							printf(esc_html__('Updated %s', 'koperasikita'), esc_html(date_i18n(get_option('date_format'), $price->updated)));
							?>
						</p>
					<?php endif; ?>
				</li>
				<?php $index++; ?>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php if (!$single) : ?>
		<div class="kk-widget-controls">
			<button type="button" class="kk-widget-nav" data-kk-gold-prev aria-label="<?php esc_attr_e('Previous brand', 'koperasikita'); ?>">
				<?php echo Icon::svg('prev', 18); ?>
			</button>
			<?php if ($showDots) : ?>
			<div class="kk-widget-dots" role="tablist" aria-label="<?php esc_attr_e('Gold brands', 'koperasikita'); ?>">
				<?php $index = 0; ?>
				<?php foreach ($brands as $slug => $price) : ?>
					<button
						type="button"
						class="kk-widget-dot<?php echo $index === 0 ? ' is-active' : ''; ?>"
						data-kk-gold-dot="<?php echo esc_attr((string) $index); ?>"
						role="tab"
						aria-label="<?php echo esc_attr($price->label); ?>"
						aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>"
					></button>
					<?php $index++; ?>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
			<button type="button" class="kk-widget-nav" data-kk-gold-next aria-label="<?php esc_attr_e('Next brand', 'koperasikita'); ?>">
				<?php echo Icon::svg('next', 18); ?>
			</button>
			<?php if ($autoplay) : ?>
				<button
					type="button"
					class="kk-widget-nav kk-widget-toggle"
					data-kk-gold-toggle
					aria-pressed="false"
					aria-label="<?php esc_attr_e('Pause gold prices', 'koperasikita'); ?>"
				>
					<span class="kk-widget-toggle-pause"><?php echo Icon::svg('pause', 18); ?></span>
					<span class="kk-widget-toggle-play" hidden><?php echo Icon::svg('play', 18); ?></span>
				</button>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
