<?php

declare(strict_types=1);

namespace KoperasiKita\Customizer;

use KoperasiKita\Assets\ViteLoader;
use KoperasiKita\Features\Weather;
use WP_Customize_Control;

/**
 * Map-based picker for the weather Default Location setting.
 *
 * The setting stores one JSON object {name, latitude, longitude} in
 * a hidden input (data-customize-setting-link), the same
 * JSON-in-a-hidden-input pattern as MarketItemsControl - the JS
 * writes the picked place into it on every change and the Customizer
 * picks the value up as one setting value. An empty value means
 * "not set": the site falls back to Padang (Weather::defaultLocation).
 *
 * The map is Leaflet with OpenStreetMap tiles, the same stack as the
 * agenda location picker: search a place or click the map, the pin
 * follows, and the name field stays editable so a hand-placed pin
 * can still carry a proper name. The map container is display: none
 * until the script marks it ready, so without JavaScript there is no
 * empty box. The OSM attribution stays - the ODbL licence requires
 * it - and the Leaflet prefix is dropped, like the agenda picker.
 */
final class WeatherDefaultLocationControl extends WP_Customize_Control
{
    public function enqueue(): void
    {
        $js = ViteLoader::js('src/ts/customizer-controls.ts');

        if ($js !== '') {
            wp_enqueue_script('kk-customizer-controls', $js, ['customize-controls'], KK_VERSION, true);
        }

        $css = ViteLoader::css('src/css/customizer-controls.css');

        if ($css !== '') {
            wp_enqueue_style('kk-customizer-controls', $css, [], KK_VERSION);
        }
    }

    public function render_content(): void
    {
        $raw = $this->value();
        $current = null;

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                $name = isset($decoded['name']) ? trim((string) $decoded['name']) : '';
                $coords = Weather::validateCoordinates($decoded['latitude'] ?? null, $decoded['longitude'] ?? null);

                if ($name !== '' && $coords !== null) {
                    $current = [
                        'name' => $name,
                        'latitude' => $coords[0],
                        'longitude' => $coords[1],
                    ];
                }
            }
        }

        $shown = $current ?? [
            'name' => Weather::DEFAULT_CITY,
            'latitude' => Weather::DEFAULT_LATITUDE,
            'longitude' => Weather::DEFAULT_LONGITUDE,
        ];
        ?>
        <span class="customize-control-title"><?php echo esc_html($this->label); ?></span>
        <?php if ($this->description !== '') : ?>
            <span class="description customize-control-description"><?php echo esc_html($this->description); ?></span>
        <?php endif; ?>
        <div
            class="kk-weather-default-location"
            data-kk-weather-default-location
            data-fallback-name="<?php echo esc_attr(Weather::DEFAULT_CITY); ?>"
            data-fallback-lat="<?php echo esc_attr((string) Weather::DEFAULT_LATITUDE); ?>"
            data-fallback-lng="<?php echo esc_attr((string) Weather::DEFAULT_LONGITUDE); ?>"
            data-searching="<?php esc_attr_e('Searching…', 'koperasikita'); ?>"
            data-no-results="<?php esc_attr_e('No places found', 'koperasikita'); ?>"
            data-unavailable="<?php esc_attr_e('Search is unavailable right now.', 'koperasikita'); ?>"
        >
            <label class="kk-weather-default-location-label" for="kk-weather-default-search"><?php esc_html_e('Search for a place…', 'koperasikita'); ?></label>
            <input
                type="search"
                id="kk-weather-default-search"
                class="kk-weather-default-location-search"
                data-kk-weather-search
                placeholder="<?php esc_attr_e('Search for a place…', 'koperasikita'); ?>"
                autocomplete="off"
                role="combobox"
                aria-expanded="false"
                aria-controls="kk-weather-default-results"
                aria-autocomplete="list"
            >
            <ul class="kk-weather-default-location-results" id="kk-weather-default-results" data-kk-weather-results role="listbox" hidden></ul>
            <div class="kk-weather-default-location-map" data-kk-weather-map></div>
            <label class="kk-weather-default-location-label" for="kk-weather-default-name"><?php esc_html_e('Place name', 'koperasikita'); ?></label>
            <input
                type="text"
                id="kk-weather-default-name"
                class="kk-weather-default-location-name"
                data-kk-weather-name
                value="<?php echo esc_attr($shown['name']); ?>"
            >
            <p class="kk-weather-default-location-coords" data-kk-weather-coords><?php echo esc_html($shown['latitude'] . ', ' . $shown['longitude']); ?></p>
            <button type="button" class="button kk-weather-default-location-reset" data-kk-weather-reset><?php esc_html_e('Reset to default', 'koperasikita'); ?></button>
            <input type="hidden" <?php $this->link(); ?> value="<?php echo esc_attr(is_string($raw) ? $raw : ''); ?>">
        </div>
        <?php
    }
}
