<?php

declare(strict_types=1);

namespace KoperasiKita\Api;

/**
 * The one AJAX contract for the whole theme.
 *
 * Every admin-ajax endpoint in the theme is registered here, through
 * `Ajax::add()`, and every one of them behaves the same way:
 *
 *  - The action name always starts with `kk_`.
 *  - Every request must carry the shared nonce (`koperasikita_nonce`,
 *    POST field `nonce`). A missing nonce answers `kk_missing_nonce`
 *    (403); a wrong one answers `kk_invalid_nonce` (403).
 *  - A mutating endpoint always names the capability it needs. A
 *    visitor without it answers `kk_forbidden` (403). Read-only
 *    endpoints pass `null` and stay open to logged-out visitors only
 *    when the feature explicitly opts in with `$nopriv = true`.
 *  - The handler returns the success `data` array, or throws an
 *    ApiException. Anything else thrown becomes `kk_internal_error`
 *    (500) with a generic message - internals never leak.
 *  - The answer is always the Response envelope, never the bare
 *    `wp_send_json_success` / `wp_send_json_error` shapes.
 *
 * The endpoints are served from the theme's own rewrite endpoint
 * (`/kk-ajax/`, `?action=kk_*`), never from admin-ajax.php: the
 * frontend posts to `Ajax::endpointUrl()`, and `serveEndpoint()`
 * dispatches the requested action from the same registry `add()`
 * builds. The rewrite follows the strip endpoint's pattern
 * (MarketHeaderIndex: add_rewrite_rule + query var +
 * template_redirect, flush on theme switch).
 *
 * Features register their endpoints from their own `register()`
 * methods; `add()` records them immediately, so there is no ordering
 * problem and no central list to keep in sync.
 */
final class Ajax
{
    /**
     * The one nonce action for every AJAX endpoint in the theme.
     */
    public const NONCE_ACTION = 'koperasikita_nonce';

    /**
     * The pretty URL of the theme's own AJAX endpoint.
     */
    public const ENDPOINT_SLUG = 'kk-ajax';

    /**
     * The query var the rewrite rule sets for the endpoint.
     */
    public const QUERY_VAR = 'kk_ajax';

    /**
     * Every registered endpoint, by action name: handler, whether it
     * answers logged-out visitors, and the capability it needs.
     * Built by add() on init, read by serveEndpoint() at
     * template_redirect - so the endpoint always knows the full set.
     *
     * @var array<string, array{handler: callable(): array<string, mixed>, nopriv: bool, capability: string|null}>
     */
    private static array $actions = [];

    /**
     * Register one endpoint.
     *
     * @param callable(): array<string, mixed> $handler Returns the success `data` array, or throws ApiException.
     * @param bool $nopriv Also answer logged-out visitors. Only for read-only endpoints.
     * @param string|null $capability Required capability, or null for no capability check.
     */
    public static function add(string $action, callable $handler, bool $nopriv = false, ?string $capability = null): void
    {
        self::$actions[$action] = [
            'handler' => $handler,
            'nopriv' => $nopriv,
            'capability' => $capability,
        ];
    }

    /**
     * Create a nonce for the shared AJAX action.
     */
    public static function nonce(): string
    {
        return wp_create_nonce(self::NONCE_ACTION);
    }

    /**
     * Public URL of the theme's AJAX endpoint. Pretty permalinks get
     * /kk-ajax/; plain permalinks get the query-var form, like the
     * strip endpoint.
     */
    public static function endpointUrl(): string
    {
        if (get_option('permalink_structure') === '') {
            return add_query_arg(self::QUERY_VAR, '1', home_url('/'));
        }

        return home_url(self::ENDPOINT_SLUG . '/');
    }

    /**
     * The endpoint's rewrite rule, query var, canonical-redirect
     * exemption and dispatcher - the same shape as the strip
     * endpoint (MarketHeaderIndex). The rule is registered
     * unconditionally; serveEndpoint() is what answers it, so a
     * feature enabled later needs no rewrite flush. The flush on
     * theme switch is the same as the PWA endpoints'.
     */
    public static function register(): void
    {
        add_rewrite_rule(
            '^' . preg_quote(self::ENDPOINT_SLUG, '/') . '/?$',
            'index.php?' . self::QUERY_VAR . '=1',
            'top'
        );
        add_filter('query_vars', [self::class, 'registerQueryVar']);
        // The canonical redirect would 301 /kk-ajax to its
        // trailing-slash version, so the POST would answer a
        // redirect instead of JSON. Disable it for this endpoint
        // only; every other URL keeps its normal redirect.
        add_filter('redirect_canonical', [self::class, 'disableCanonicalRedirect'], 10, 2);
        add_action('template_redirect', [self::class, 'serveEndpoint']);
        add_action('after_switch_theme', 'flush_rewrite_rules');
    }

    /** @param string[] $vars */
    public static function registerQueryVar(array $vars): array
    {
        $vars[] = self::QUERY_VAR;

        return $vars;
    }

    /**
     * Disable WordPress's canonical (trailing-slash) redirect for
     * the AJAX endpoint. Returning false keeps the request on the
     * exact URL the browser asked for, so the endpoint answers
     * with a plain 200 instead of a 301.
     *
     * @param string|false $redirectUrl The URL WordPress wants to redirect to, or false.
     * @param string $requestedUrl The URL the browser actually asked for.
     * @return string|false False for the AJAX endpoint, untouched otherwise.
     */
    public static function disableCanonicalRedirect($redirectUrl, string $requestedUrl)
    {
        if (get_query_var(self::QUERY_VAR) === '1') {
            return false;
        }

        return $redirectUrl;
    }

    /**
     * Serves the AJAX endpoint: looks the requested action up in the
     * registry and runs it through the same dispatch() the endpoints
     * always used, so the nonce, capability and envelope rules are
     * unchanged. An unknown action answers kk_not_found (404); a
     * logged-out visitor calling an endpoint that did not opt into
     * nopriv answers kk_forbidden (403). Exits after answering, so
     * WordPress never renders a page behind it.
     */
    public static function serveEndpoint(): void
    {
        if (get_query_var(self::QUERY_VAR) !== '1') {
            return;
        }

        // admin-ajax.php sends no-cache headers; the rewrite
        // endpoint answers POSTs that must never be cached either.
        nocache_headers();

        $rawAction = isset($_REQUEST['action']) ? wp_unslash((string) $_REQUEST['action']) : '';
        $action = sanitize_key($rawAction);

        if ($action === '' || !isset(self::$actions[$action])) {
            Response::sendError(Response::ERR_NOT_FOUND, __('Unknown action.', 'koperasikita'), 404);

            return;
        }

        $endpoint = self::$actions[$action];

        if (!is_user_logged_in() && !$endpoint['nopriv']) {
            Response::sendError(Response::ERR_FORBIDDEN, __('You do not have permission to do that.', 'koperasikita'), 403);

            return;
        }

        self::dispatch($endpoint['handler'], $endpoint['capability']);
    }

    /**
     * Run one endpoint: verify the nonce, check the capability, call
     * the handler, and answer with the Response envelope.
     *
     * @param callable(): array<string, mixed> $handler
     */
    public static function dispatch(callable $handler, ?string $capability = null): void
    {
        $rawNonce = $_POST['nonce'] ?? '';
        $nonce = is_string($rawNonce) ? sanitize_key(wp_unslash($rawNonce)) : '';

        if ($nonce === '') {
            Response::sendError(Response::ERR_MISSING_NONCE, __('Missing security token. Please reload the page and try again.', 'koperasikita'), 403);

            return;
        }

        if (!wp_verify_nonce($nonce, self::NONCE_ACTION)) {
            Response::sendError(Response::ERR_INVALID_NONCE, __('Security token expired. Please reload the page and try again.', 'koperasikita'), 403);

            return;
        }

        if ($capability !== null && !current_user_can($capability)) {
            Response::sendError(Response::ERR_FORBIDDEN, __('You do not have permission to do that.', 'koperasikita'), 403);

            return;
        }

        try {
            $data = $handler();

            if (!is_array($data)) {
                throw new ApiException(Response::ERR_INTERNAL, __('Unexpected response from the server.', 'koperasikita'), 500);
            }

            Response::sendSuccess($data);
        } catch (ApiException $exception) {
            Response::sendError($exception->errorCode(), $exception->getMessage(), $exception->httpStatus());
        } catch (\Throwable $exception) {
            // Never leak internals: log nothing here (WP already logs
            // fatals), just answer with the generic code.
            Response::sendError(Response::ERR_INTERNAL, __('Request failed. Please try again later.', 'koperasikita'), 500);
        }
    }
}
