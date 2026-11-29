<?php

declare(strict_types=1);

namespace KoperasiKita\Features;

use KoperasiKita\Api\Ajax;
use KoperasiKita\Api\ApiException;
use KoperasiKita\Api\Hooks;
use KoperasiKita\Api\Response;
use KoperasiKita\Icons\Icon;
use KoperasiKita\Providers\OpenMeteoProvider;
use KoperasiKita\Providers\WeatherProvider;

/**
 * Weather module - the facade.
 *
 * This class owns the module's public surface: the default location,
 * the quick-pick cities, city resolution, the WMO code labels, the
 * widget HTML and the AJAX handlers. All fetching lives in the
 * WeatherProvider implementations (the built-in default is the keyless
 * Open-Meteo provider); third parties replace or extend it through the
 * `koperasikita/weather/providers` filter.
 *
 * When the module is disabled this class registers nothing at all: no AJAX
 * endpoints, no top-bar weather, no widget output and no weather assets.
 * The frontend bundle is guarded the same way by `kkData.isWeatherEnabled`.
 */
final class Weather
{
    public const DEFAULT_CITY = 'Padang';

    public const DEFAULT_LATITUDE = -0.9471;

    public const DEFAULT_LONGITUDE = 100.4172;

    /** Most locations one weather widget may carry. */
    public const MAX_LOCATIONS = 10;

    /**
     * Clean a locations list into its canonical shape: one row per
     * place, `{name, latitude, longitude}`, duplicates dropped (same
     * name or same coordinates within ~1 km) and capped at
     * MAX_LOCATIONS. Rows may be arrays or objects - the block
     * editor and the widget form both feed this.
     *
     * @param mixed $locations
     * @return array<int, array{name: string, latitude: float, longitude: float}>
     */
    public static function sanitizeLocations($locations): array
    {
        if (!is_array($locations)) {
            return [];
        }

        $clean = [];

        foreach ($locations as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }

            if (!is_array($row)) {
                continue;
            }

            $name = isset($row['name']) ? trim((string) $row['name']) : '';

            if ($name === '') {
                continue;
            }

            $coords = self::validateCoordinates($row['latitude'] ?? null, $row['longitude'] ?? null);

            if ($coords === null) {
                continue;
            }

            $candidate = [
                'name' => $name,
                'latitude' => $coords[0],
                'longitude' => $coords[1],
            ];

            // The full hierarchy ("Kelurahan, Kecamatan, Kota/Kab")
            // rides along when the location came from reverse geocoding,
            // so the widget can put it in the title attribute. It is
            // dropped when it adds nothing over the display name.
            $fullName = isset($row['fullName']) ? trim((string) $row['fullName']) : '';

            if ($fullName !== '' && $fullName !== $name) {
                $candidate['fullName'] = $fullName;
            }

            $duplicate = false;

            foreach ($clean as $kept) {
                if (
                    mb_strtolower($kept['name']) === mb_strtolower($name)
                    || (abs($kept['latitude'] - $coords[0]) < 0.01 && abs($kept['longitude'] - $coords[1]) < 0.01)
                ) {
                    $duplicate = true;
                    break;
                }
            }

            if ($duplicate) {
                continue;
            }

            $clean[] = $candidate;

            if (count($clean) >= self::MAX_LOCATIONS) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Parse the classic-form locations textarea: one location per
     * line, `Name, latitude, longitude`. Blank and invalid lines are
     * skipped, never stored.
     *
     * @return array<int, array{name: string, latitude: float, longitude: float}>
     */
    public static function parseLocationsText(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $parts = array_map('trim', explode(',', (string) $line));

            if (count($parts) !== 3 || $parts[0] === '') {
                continue;
            }

            $rows[] = [
                'name' => $parts[0],
                'latitude' => $parts[1],
                'longitude' => $parts[2],
            ];
        }

        return self::sanitizeLocations($rows);
    }

    /**
     * The inverse of parseLocationsText: one `Name, lat, lng` line
     * per location, for the classic-form textarea value.
     *
     * @param array<int, array{name: string, latitude: float, longitude: float}> $locations
     */
    public static function locationsText(array $locations): string
    {
        $lines = [];

        foreach (self::sanitizeLocations($locations) as $location) {
            $lines[] = $location['name'] . ', ' . $location['latitude'] . ', ' . $location['longitude'];
        }

        return implode("\n", $lines);
    }

    public static function isEnabled(): bool
    {
        return Features::isEnabled('weather');
    }

    public static function register(): void
    {
        if (!self::isEnabled()) {
            return;
        }

        Ajax::add('kk_weather', [self::class, 'ajaxCurrent'], true);
        Ajax::add('kk_weather_search', [self::class, 'ajaxSearch'], true);
        Ajax::add('kk_weather_reverse', [self::class, 'ajaxReverse'], true);
    }

    /**
     * Registered weather providers, keyed by id. Third parties plug in
     * through the `koperasikita/weather/providers` filter; entries that
     * do not implement WeatherProvider are dropped.
     *
     * @return array<string, WeatherProvider>
     */
    public static function providers(): array
    {
        $providers = apply_filters(Hooks::WEATHER_PROVIDERS, [
            'open-meteo' => new OpenMeteoProvider(),
        ]);

        if (!is_array($providers)) {
            return ['open-meteo' => new OpenMeteoProvider()];
        }

        $valid = [];

        foreach ($providers as $id => $provider) {
            if ($provider instanceof WeatherProvider && is_string($id) && $id !== '') {
                $valid[$id] = $provider;
            }
        }

        if ($valid === []) {
            return ['open-meteo' => new OpenMeteoProvider()];
        }

        return $valid;
    }

    /**
     * The provider that answers requests: `open-meteo` when present,
     * otherwise the first registered provider.
     */
    public static function provider(): WeatherProvider
    {
        $providers = self::providers();

        if (isset($providers['open-meteo'])) {
            return $providers['open-meteo'];
        }

        return reset($providers);
    }

    /**
     * The fallback location used when the visitor has not picked one.
     *
     * The Customizer Default Location setting (kk_weather_default_location)
     * overrides the built-in Padang fallback; an empty or invalid stored
     * value falls back to it, so the site always has a default.
     *
     * @return array{name: string, latitude: float, longitude: float}
     */
    public static function defaultLocation(): array
    {
        $fallback = [
            'name' => self::DEFAULT_CITY,
            'latitude' => self::DEFAULT_LATITUDE,
            'longitude' => self::DEFAULT_LONGITUDE,
        ];

        $raw = \KK\ThemeMod::get('kk_weather_default_location', '');

        if (!is_string($raw) || $raw === '') {
            return $fallback;
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            return $fallback;
        }

        $name = isset($decoded['name']) ? trim((string) $decoded['name']) : '';

        if ($name === '') {
            return $fallback;
        }

        $coords = self::validateCoordinates($decoded['latitude'] ?? null, $decoded['longitude'] ?? null);

        if ($coords === null) {
            return $fallback;
        }

        return [
            'name' => $name,
            'latitude' => $coords[0],
            'longitude' => $coords[1],
        ];
    }

    /**
     * Quick-pick cities shown in the location picker strip. Third
     * parties may replace the list through the
     * `koperasikita/weather/quick_cities` filter.
     *
     * @return array<int, array{name: string, latitude: float, longitude: float}>
     */
    public static function quickCities(): array
    {
        $cities = apply_filters(Hooks::WEATHER_QUICK_CITIES, [
            ['name' => 'Padang', 'latitude' => -0.9471, 'longitude' => 100.4172],
            ['name' => 'Jakarta', 'latitude' => -6.2088, 'longitude' => 106.8456],
            ['name' => 'Bandung', 'latitude' => -6.9175, 'longitude' => 107.6191],
            ['name' => 'Surabaya', 'latitude' => -7.2575, 'longitude' => 112.7521],
            ['name' => 'Medan', 'latitude' => 3.5952, 'longitude' => 98.6722],
        ]);

        if (!is_array($cities)) {
            return [];
        }

        $clean = [];

        foreach ($cities as $city) {
            if (!is_array($city) || !isset($city['name'], $city['latitude'], $city['longitude'])) {
                continue;
            }

            $coords = self::validateCoordinates($city['latitude'], $city['longitude']);

            if ($coords === null) {
                continue;
            }

            $name = trim((string) $city['name']);

            if ($name === '') {
                continue;
            }

            $clean[] = [
                'name' => $name,
                'latitude' => $coords[0],
                'longitude' => $coords[1],
            ];
        }

        return $clean;
    }

    /**
     * Fetch the current weather for a location.
     *
     * Returns null when the provider cannot be reached or answers with
     * unusable data. Callers must render an honest empty state, never
     * invented numbers.
     *
     * @param array{name: string, latitude: float, longitude: float} $location
     * @return array{name: string, latitude: float, longitude: float, temperature: float, feels_like: float|null, humidity: int|null, wind_speed: float|null, wind_direction: int|null, high: float|null, low: float|null, code: int, condition: string}|null
     */
    public static function current(array $location): ?array
    {
        return self::provider()->current($location);
    }

    /**
     * Search places by name through the provider geocoding endpoint.
     *
     * @return array<int, array{name: string, latitude: float, longitude: float, country: string}>
     */
    public static function search(string $query): array
    {
        return self::provider()->search($query);
    }

    /**
     * Human-readable label for a WMO weather code.
     */
    public static function codeLabel(int $code): string
    {
        return OpenMeteoProvider::codeLabel($code);
    }

    /**
     * Clamp a resolved temperature unit to the three display units.
     * Anything else falls back to Celsius.
     */
    public static function sanitizeTempUnit(string $unit): string
    {
        return in_array($unit, ['celsius', 'fahrenheit', 'kelvin'], true) ? $unit : 'celsius';
    }

    /**
     * Clamp a stored temperature-unit setting to the four values the
     * widget offers. 'auto' follows the site-wide Customizer unit;
     * anything else falls back to 'auto'.
     */
    public static function sanitizeTempUnitSetting(string $unit): string
    {
        return in_array($unit, ['auto', 'celsius', 'fahrenheit', 'kelvin'], true) ? $unit : 'auto';
    }

    /**
     * Resolve a stored temperature-unit setting to a display unit.
     * 'auto' follows the site-wide Customizer unit (Celsius or
     * Fahrenheit); an explicit unit is used as-is.
     */
    public static function resolveTempUnit(string $unit): string
    {
        $unit = self::sanitizeTempUnitSetting($unit);

        if ($unit !== 'auto') {
            return $unit;
        }

        $site = \KK\ThemeMod::get('kk_weather_unit', 'celsius');

        return in_array($site, ['celsius', 'fahrenheit'], true) ? (string) $site : 'celsius';
    }

    /**
     * Convert a Celsius temperature to the display unit.
     */
    public static function convertTemp(float $celsius, string $unit): float
    {
        if ($unit === 'fahrenheit') {
            return ($celsius * 9) / 5 + 32;
        }

        if ($unit === 'kelvin') {
            return $celsius + 273.15;
        }

        return $celsius;
    }

    /**
     * The unit label shown after a temperature: the degree mark is
     * part of the label for Celsius and Fahrenheit; Kelvin takes
     * none.
     */
    public static function tempUnitLabel(string $unit): string
    {
        if ($unit === 'fahrenheit') {
            return '&deg;F';
        }

        if ($unit === 'kelvin') {
            return 'K';
        }

        return '&deg;C';
    }

    /**
     * The degree mark for a temperature pair (high / low): Celsius
     * and Fahrenheit mark each number, Kelvin marks neither.
     */
    public static function tempDegreeMark(string $unit): string
    {
        return $unit === 'kelvin' ? '' : '&deg;';
    }

    /**
     * Render the inner markup for one fetched forecast.
     *
     * The widget uses this for its server-side first paint; the frontend
     * script re-renders the same shape when the visitor picks another
     * location. Keep the two in sync.
     *
     * @param array{temperature: float, feels_like: float|null, humidity: int|null, wind_speed: float|null, high: float|null, low: float|null, code: int, condition: string} $weather
     */
    public static function renderCurrentHtml(array $weather, bool $showDetails, bool $showIcon = true, string $unit = 'celsius'): string
    {
        $unit = self::sanitizeTempUnit($unit);
        $temperature = number_format_i18n(self::convertTemp((float) $weather['temperature'], $unit), 0);

        $icon = $showIcon
            ? '<span class="kk-weather-icon" aria-hidden="true">' . Icon::svg(self::codeIcon((int) ($weather['code'] ?? 3)), 28) . '</span>'
            : '';
        $html = '<div class="kk-weather-now">' . $icon . '<p class="kk-weather-temp">' . esc_html($temperature) . '<span aria-hidden="true">' . self::tempUnitLabel($unit) . '</span></p></div>';
        $html .= '<p class="kk-weather-condition">' . esc_html((string) $weather['condition']) . '</p>';

        if ($showDetails) {
            $details = [];

            if ($weather['feels_like'] !== null) {
                $details[] = '<li><span>' . esc_html__('Feels like', 'koperasikita') . '</span><strong>'
                    . esc_html(number_format_i18n(self::convertTemp((float) $weather['feels_like'], $unit), 0)) . self::tempUnitLabel($unit) . '</strong></li>';
            }

            if ($weather['high'] !== null && $weather['low'] !== null) {
                $degree = self::tempDegreeMark($unit);
                $letter = $unit === 'fahrenheit' ? 'F' : ($unit === 'kelvin' ? 'K' : 'C');
                $details[] = '<li><span>' . esc_html__('High / Low', 'koperasikita') . '</span><strong>'
                    . esc_html(number_format_i18n(self::convertTemp((float) $weather['high'], $unit), 0)) . $degree . ' / '
                    . esc_html(number_format_i18n(self::convertTemp((float) $weather['low'], $unit), 0)) . $degree . $letter . '</strong></li>';
            }

            if ($weather['humidity'] !== null) {
                $details[] = '<li><span>' . esc_html__('Humidity', 'koperasikita') . '</span><strong>'
                    . esc_html(number_format_i18n((int) $weather['humidity'])) . '%</strong></li>';
            }

            if ($weather['wind_speed'] !== null) {
                $details[] = '<li><span>' . esc_html__('Wind', 'koperasikita') . '</span><strong>'
                    . esc_html(number_format_i18n((float) $weather['wind_speed'], 0)) . ' km/h</strong></li>';
            }

            if ($details !== []) {
                $html .= '<ul class="kk-weather-details">' . implode('', $details) . '</ul>';
            }
        }

        return $html;
    }

    /**
     * Resolve a city name to coordinates, or null when it cannot be
     * found anywhere.
     *
     * Quick-pick cities resolve locally; anything else goes through
     * the provider geocoder. Unlike resolveCity() this never falls
     * back to the default city, so callers that must tell "unknown
     * city" apart from "Padang" (the REST route) can do so.
     *
     * @return array{name: string, latitude: float, longitude: float}|null
     */
    public static function findCity(string $city): ?array
    {
        $city = trim($city);

        if ($city === '') {
            return null;
        }

        foreach (self::quickCities() as $quick) {
            if (mb_strtolower($quick['name']) === mb_strtolower($city)) {
                return $quick;
            }
        }

        $results = self::search($city);

        if ($results === []) {
            return null;
        }

        return [
            'name' => $results[0]['name'],
            'latitude' => $results[0]['latitude'],
            'longitude' => $results[0]['longitude'],
        ];
    }

    /**
     * Resolve a widget's configured city name to coordinates.
     *
     * Quick-pick cities resolve locally; anything else goes through the
     * geocoder and falls back to the default city when it cannot be found.
     *
     * @return array{name: string, latitude: float, longitude: float}
     */
    public static function resolveCity(string $city): array
    {
        return self::findCity($city) ?? self::defaultLocation();
    }

    /**
     * AJAX: current weather for coordinates (or a city name).
     *
     * Called through Api\Ajax, which already verified the nonce.
     * Returns the success `data` array, or throws on upstream failure.
     *
     * @return array{weather: array{name: string, latitude: float, longitude: float, temperature: float, feels_like: float|null, humidity: int|null, wind_speed: float|null, wind_direction: int|null, high: float|null, low: float|null, code: int, condition: string, icon: string}}
     */
    public static function ajaxCurrent(): array
    {
        $coordinates = self::validateCoordinates(
            isset($_POST['latitude']) ? wp_unslash($_POST['latitude']) : null,
            isset($_POST['longitude']) ? wp_unslash($_POST['longitude']) : null
        );

        if ($coordinates !== null) {
            $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
            $location = [
                'name' => $name !== '' ? $name : self::defaultLocation()['name'],
                'latitude' => $coordinates[0],
                'longitude' => $coordinates[1],
            ];
        } else {
            $city = isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
            $location = self::resolveCity($city);
        }

        $weather = self::current($location);

        if ($weather === null) {
            throw new ApiException(
                Response::ERR_UPSTREAM_FAILED,
                __('Weather is unavailable right now. Please try again later.', 'koperasikita'),
                503
            );
        }

        // The condition icon is presentation, not provider data: the
        // provider's cached shape stays untouched and the facade adds
        // the rendered SVG here, so the top bar can show it.
        $weather['icon'] = Icon::svg(self::codeIcon((int) $weather['code']), 18);

        return ['weather' => $weather];
    }

    /**
     * AJAX: place search for the location picker.
     *
     * Called through Api\Ajax, which already verified the nonce.
     *
     * @return array{results: array<int, array{name: string, latitude: float, longitude: float, country: string}>}
     */
    public static function ajaxSearch(): array
    {
        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';

        return ['results' => self::search($query)];
    }

    /**
     * AJAX: area name for coordinates (reverse geocoding).
     *
     * A GPS fix or a typed coordinate pair has no name of its own, so
     * the top bar used to show the anonymous "My location" / "Custom
     * location". This resolves the coordinates to their area - kelurahan,
     * kecamatan and kota/kabupaten - so the top bar reads "Pakis,
     * Kabupaten Malang" instead of just "Kabupaten Malang". Returns
     * null names (never an error) when the place cannot be resolved;
     * the caller keeps the generic label then.
     *
     * Called through Api\Ajax, which already verified the nonce.
     *
     * @return array{name: string|null, fullName: string|null, kelurahan: string|null, kecamatan: string|null, kota: string|null}
     */
    public static function ajaxReverse(): array
    {
        $coordinates = self::validateCoordinates(
            isset($_POST['latitude']) ? wp_unslash($_POST['latitude']) : null,
            isset($_POST['longitude']) ? wp_unslash($_POST['longitude']) : null
        );

        if ($coordinates === null) {
            return ['name' => null, 'fullName' => null, 'kelurahan' => null, 'kecamatan' => null, 'kota' => null];
        }

        $details = self::reverseGeocodeDetails($coordinates[0], $coordinates[1]);

        if ($details === null) {
            return ['name' => null, 'fullName' => null, 'kelurahan' => null, 'kecamatan' => null, 'kota' => null];
        }

        return $details;
    }

    /**
     * Resolve coordinates to the name of the area they sit in.
     *
     * Short display name: the most specific level available (kelurahan,
     * else kecamatan) plus the kota/kabupaten - "Piai Tangah, Padang",
     * "Pakis, Kabupaten Malang", or just "Padang" when no finer level
     * resolves. The full hierarchy lives in reverseGeocodeDetails().
     */
    public static function reverseGeocode(float $latitude, float $longitude): ?string
    {
        $details = self::reverseGeocodeDetails($latitude, $longitude);

        return $details === null ? null : $details['name'];
    }

    /**
     * Resolve coordinates to the area hierarchy: kelurahan (urban ward /
     * village), kecamatan (district) and kota/kabupaten (city/regency).
     *
     * Two keyless Nominatim reverse lookups: zoom 16 for the fine level
     * (suburb/village - the kelurahan) and zoom 12 for the district
     * level (town - the kecamatan) plus the city/regency. One zoom
     * cannot give all three: at zoom 10 Pakis resolves to only
     * "Kabupaten Malang", while zoom 12 gives "Pakis, Kabupaten
     * Malang" and zoom 16 gives the kelurahan. The second lookup is
     * skipped when the fine one already carries a district. Only
     * successful hierarchies are cached (30 days); a failure is
     * retried on the next lookup instead of caching an empty answer.
     *
     * This lives on the facade, not on the WeatherProvider contract:
     * reverse geocoding is city resolution (the facade's job), and
     * adding it to the interface would break third-party providers.
     *
     * @return array{kelurahan: string|null, kecamatan: string|null, kota: string|null, name: string, fullName: string}|null
     */
    public static function reverseGeocodeDetails(float $latitude, float $longitude): ?array
    {
        $cacheKey = 'kk_weather_reverse_' . md5(round($latitude, 2) . ',' . round($longitude, 2));
        $cached = get_transient($cacheKey);

        if (is_array($cached) && isset($cached['name']) && is_string($cached['name'])) {
            return $cached;
        }

        // A single-string entry is the pre-hierarchy cache shape: it
        // only ever held the city/regency, so treat it as the kota.
        if (is_string($cached) && $cached !== '') {
            return ['kelurahan' => null, 'kecamatan' => null, 'kota' => $cached, 'name' => $cached, 'fullName' => $cached];
        }

        $fine = self::nominatimReverse($latitude, $longitude, 16);
        $district = null;

        if ($fine === null || self::addressPart($fine, ['town', 'city_district']) === null) {
            $district = self::nominatimReverse($latitude, $longitude, 12);
        }

        if ($fine === null && $district === null) {
            return null;
        }

        $kelurahan = self::addressPart($fine, ['suburb', 'village']);
        $kecamatan = self::addressPart($district, ['town', 'city_district'])
            ?? self::addressPart($fine, ['town', 'city_district']);
        $kota = self::addressPart($district, ['city', 'county'])
            ?? self::addressPart($fine, ['city', 'county']);

        // A fine level that duplicates the district or the city is not
        // a level of its own.
        if ($kelurahan !== null && ($kelurahan === $kecamatan || $kelurahan === $kota)) {
            $kelurahan = null;
        }

        if ($kecamatan !== null && $kecamatan === $kota) {
            $kecamatan = null;
        }

        if ($kota === null) {
            // No city/regency at all: fall back to the province so the
            // place still has a name.
            $kota = self::addressPart($district, ['state']) ?? self::addressPart($fine, ['state']);
        }

        if ($kota === null) {
            return null;
        }

        $specific = $kelurahan ?? $kecamatan;
        $name = $specific !== null ? $specific . ', ' . $kota : $kota;
        $parts = array_values(array_filter(
            [$kelurahan, $kecamatan, $kota],
            static fn ($part) => $part !== null && $part !== ''
        ));

        $details = [
            'kelurahan' => $kelurahan,
            'kecamatan' => $kecamatan,
            'kota' => $kota,
            'name' => $name,
            'fullName' => implode(', ', $parts),
        ];

        set_transient($cacheKey, $details, 30 * DAY_IN_SECONDS);

        return $details;
    }

    /**
     * One keyless Nominatim reverse lookup at the given zoom, returning
     * the address parts or null when the lookup fails.
     *
     * @return array<string, mixed>|null
     */
    private static function nominatimReverse(float $latitude, float $longitude, int $zoom): ?array
    {
        $url = add_query_arg(
            [
                'format' => 'jsonv2',
                'lat' => $latitude,
                'lon' => $longitude,
                'zoom' => $zoom,
                'addressdetails' => 1,
                'accept-language' => 'en',
            ],
            'https://nominatim.openstreetmap.org/reverse'
        );

        $response = wp_remote_get($url, [
            'timeout' => 5,
            'user-agent' => 'KoperasiKita/1.0 (+' . home_url() . ')',
        ]);

        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if (!is_array($body) || !isset($body['address']) || !is_array($body['address'])) {
            return null;
        }

        return $body['address'];
    }

    /**
     * First non-empty sanitized string among the address keys, or null.
     *
     * @param array<string, mixed>|null $address
     * @param string[] $keys
     */
    private static function addressPart(?array $address, array $keys): ?string
    {
        if ($address === null) {
            return null;
        }

        foreach ($keys as $key) {
            if (!isset($address[$key]) || !is_string($address[$key])) {
                continue;
            }

            $value = sanitize_text_field($address[$key]);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Icon name for a WMO weather code, for the top-bar weather icon.
     */
    public static function codeIcon(int $code): string
    {
        if ($code === 0 || $code === 1) {
            return 'sun';
        }

        if ($code === 2 || $code === 3 || $code === 45 || $code === 48) {
            return 'cloud';
        }

        if ($code >= 51 && $code <= 57) {
            return 'cloud-drizzle';
        }

        if (($code >= 61 && $code <= 67) || ($code >= 80 && $code <= 82)) {
            return 'cloud-rain';
        }

        if ($code === 71 || $code === 73 || $code === 75 || $code === 77 || $code === 85 || $code === 86) {
            return 'cloud-snow';
        }

        if ($code === 95 || $code === 96 || $code === 99) {
            return 'cloud-lightning';
        }

        return 'cloud';
    }

    /**
     * Validate raw latitude/longitude input. Returns [lat, lon] or null.
     *
     * @param mixed $latitude
     * @param mixed $longitude
     * @return array{0: float, 1: float}|null
     */
    public static function validateCoordinates($latitude, $longitude): ?array
    {
        if ($latitude === null || $longitude === null || $latitude === '' || $longitude === '') {
            return null;
        }

        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        if (!is_finite($latitude) || !is_finite($longitude)) {
            return null;
        }

        if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
            return null;
        }

        return [$latitude, $longitude];
    }
}
