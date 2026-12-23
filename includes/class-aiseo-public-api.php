<?php
/**
 * Opt-in read-only public discovery API. Both transports use the same allowlist.
 *
 * @package AISEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AISEO_Public_API {
    const DOCS = '/api/praison-seo/';
    const ROOT = '/api/praison-seo/v1/';
    const SPEC = '/openapi.json';
    const MCP = '/.well-known/mcp';
    const VERSIONS = array('2025-11-25', '2025-06-18', '2025-03-26');
    const MAX_BODY = 16384;

    public function init() {
        // Before canonical guesses and Markdown 404 handling, after WP has resolved real content.
        add_action('template_redirect', array($this, 'serve'), -5);
        add_filter('aiseo_mcp_server_card', array($this, 'server_card'));
        add_action('wp_head', array($this, 'discovery_links'));
        if (self::fallback_enabled()) {
            // WordPress 5.4 has no do_redirect_guess_404_permalink filter.
            add_filter('redirect_canonical', array($this, 'allow_guess'));
            add_action('template_redirect', array($this, 'fallback'), 11);
        }
    }

    /** Optional, never take ownership of a site's existing REST prefix or page. */
    public static function fallback_enabled() {
        return (AISEO_Agent_Discovery::get_settings()['api_fallback'] ?? '0') === '1'
            && self::enabled() && trim(rest_get_url_prefix(), '/') !== 'api';
    }

    private function fallback_path() {
        global $wp;
        if (!is_404() || !self::fallback_enabled() || is_admin() || wp_doing_ajax() || is_feed() || is_preview()
            || (defined('REST_REQUEST') && REST_REQUEST) || headers_sent()
            || !isset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'])
            || !in_array(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])), array('GET', 'HEAD'), true)) {
            return '';
        }
        $path = wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH);
        $prefix = wp_parse_url(home_url('/api/'), PHP_URL_PATH);
        if (!is_string($path) || strpos(trailingslashit($path), $prefix) !== 0
            || array_diff(array_keys((array) $wp->query_vars), array('name', 'pagename', 'page', 'attachment', 'error', 'category_name'))
            || get_page_by_path('api') || !apply_filters('aiseo_public_api_fallback', true, $path)) {
            return '';
        }
        return untrailingslashit($path) === untrailingslashit($prefix) ? 'guide' : 'missing';
    }

    public function allow_guess($allow) {
        return $allow && $this->fallback_path() !== '' ? false : $allow;
    }

    public function fallback() {
        $kind = $this->fallback_path();
        if ($kind === '' || http_response_code() !== 404) {
            return;
        }
        foreach (headers_list() as $line) {
            if (stripos($line, 'Location:') === 0 || (stripos($line, 'Content-Type:') === 0 && stripos($line, 'text/html') === false)) {
                return;
            }
        }
        AISEO_Agent_Discovery::prevent_page_cache();
        nocache_headers();
        if ($kind === 'guide') {
            if (wp_safe_redirect(home_url(self::DOCS), 302)) {
                exit;
            }
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');
        header('Content-Type: application/json; charset=UTF-8');
        if (isset($_SERVER['REQUEST_METHOD']) && 'HEAD' === sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) {
            exit;
        }
        wp_send_json(self::error_body('not_found', 'No such API operation.', 'See ' . home_url(self::DOCS)), 404);
    }

    public function discovery_links() {
        if (!is_front_page() || !self::enabled()) {
            return;
        }
        printf('<link rel="service-doc" type="text/html" href="%s">' . "\n", esc_url(home_url(self::DOCS)));
        printf('<link rel="service-desc" type="application/vnd.oai.openapi+json" href="%s">' . "\n", esc_url(home_url(self::SPEC)));
    }

    public static function enabled() {
        $settings = AISEO_Agent_Discovery::get_settings();
        return ($settings['public_api'] ?? '0') === '1' && AISEO_Agent_Discovery::is_site_public();
    }

    public function server_card($card) {
        if (self::enabled() && ($card['endpoint'] ?? '') === home_url(self::MCP)) {
            $card['authentication'] = array('type' => 'none');
            $card['documentationUrl'] = home_url(self::DOCS);
        }
        return $card;
    }

    /** Keep custom WordPress rewrites and existing pages in control of their own URLs. */
    public static function route($uri) {
        $path = wp_parse_url($uri, PHP_URL_PATH);
        $base = trailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
        if (!is_string($path) || strpos($path, $base) !== 0) {
            return '';
        }
        $route = '/' . trim(substr($path, strlen($base)), '/');
        if (in_array($route, array(self::SPEC, self::MCP, untrailingslashit(self::DOCS)), true)
            || strpos($route . '/', self::ROOT) === 0) {
            return $route;
        }
        return '';
    }

    private static function error_body($code, $message, $hint) {
        return array('code' => $code, 'message' => $message, 'hint' => $hint);
    }

    public function serve() {
        if (is_admin() || wp_doing_ajax() || !is_404()) {
            return;
        }
        $route = self::route(isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '');
        if ($route === '' || !self::enabled()) {
            return;
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        // Membership checks must run without the caller's WordPress privileges.
        if (is_user_logged_in()) {
            wp_set_current_user(0);
        }
        AISEO_Agent_Discovery::prevent_page_cache();
        nocache_headers();
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        if ($route !== untrailingslashit(self::DOCS)) {
            header('X-Robots-Tag: noindex');
        }
        if ($route === self::MCP) {
            $this->serve_mcp($method);
        }
        if (!in_array($method, array('GET', 'HEAD'), true)) {
            header('Allow: GET, HEAD');
            wp_send_json(self::error_body('method_not_allowed', 'This API is read-only.', 'Use GET or HEAD.'), 405);
        }
        if ($route === untrailingslashit(self::DOCS)) {
            status_header(200);
            header('Content-Type: text/html; charset=UTF-8');
            if ($method !== 'HEAD') {
                $this->docs();
            }
            exit;
        }
        if ($route !== self::SPEC) {
            AISEO_Public_Rate_Limit::enforce();
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only listing.
        $limit = isset($_GET['limit']) ? sanitize_text_field(wp_unslash($_GET['limit'])) : '5';
        list($status, $body) = self::get($route, $limit);
        if ($method === 'HEAD') {
            status_header($status);
            header('Content-Type: application/json; charset=UTF-8');
            exit;
        }
        wp_send_json($body, $status);
    }

    /** Return the same limited public projection regardless of the visitor's credentials. */
    private static function recent_posts($limit) {
        $items = array();
        $query = new WP_Query(array(
            'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
            'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
            'posts_per_page' => 30, 'no_found_rows' => true, 'ignore_sticky_posts' => true,
            'update_post_term_cache' => false,
        ));
        foreach ($query->posts as $post) {
            if (!$post instanceof WP_Post || $post->post_type !== 'post' || !AISEO_Agent_Discovery::is_post_publicly_exposable($post)) {
                continue;
            }
            $url = AISEO_Meta::local_canonical_url($post);
            $title = trim(wp_strip_all_tags($post->post_title, true));
            if ($url !== '' && $title !== '') {
                $items[] = array('title' => $title, 'url' => $url);
            }
            if (count($items) >= $limit) {
                break;
            }
        }
        return array('posts' => $items);
    }

    public static function get($route, $limit = '5') {
        if (self::enabled()) {
            if ($route === self::SPEC) {
                return array(200, self::spec());
            }
            if (trailingslashit($route) === self::ROOT) {
                return array(200, array(
                    'home' => home_url('/'), 'documentation' => home_url(self::DOCS),
                    'openapi' => home_url(self::SPEC), 'posts' => home_url(self::ROOT . 'posts'),
                    'mcp' => home_url(self::MCP),
                ));
            }
            if (untrailingslashit($route) === self::ROOT . 'posts') {
                if (!is_string($limit) || !preg_match('/^(?:[1-9]|10)$/D', $limit)) {
                    return array(400, self::error_body('invalid_limit', 'Invalid post limit.', 'Use an integer from 1 to 10, e.g. ?limit=3.'));
                }
                // PHP callers of get() and rpc() can bypass the HTTP visitor setup.
                $user_id = get_current_user_id();
                if ($user_id) {
                    wp_set_current_user(0);
                }
                try {
                    return array(200, self::recent_posts((int) $limit));
                } finally {
                    if ($user_id) {
                        wp_set_current_user($user_id);
                    }
                }
            }
        }
        return array(404, self::error_body('not_found', 'No such public operation.', 'Check the path in ' . home_url(self::SPEC)));
    }

    /** One contract for OpenAPI operations and MCP tools. */
    private static function operations() {
        $uri = array('type' => 'string', 'format' => 'uri');
        $post = array('type' => 'object', 'required' => array('title', 'url'),
            'properties' => array('title' => array('type' => 'string'), 'url' => $uri));
        return array(
            'getSiteResources' => array(
                'path' => self::ROOT,
                'description' => 'Find this site’s public documentation, API, recent posts and MCP endpoint.',
                'inputs' => array(),
                'outputs' => array_fill_keys(array('home', 'documentation', 'openapi', 'posts', 'mcp'), $uri),
            ),
            'listRecentPosts' => array(
                'path' => self::ROOT . 'posts',
                'description' => 'List eligible public post titles and canonical links, newest first. Excluded posts can shorten the result.',
                'inputs' => array('limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'default' => 5)),
                'outputs' => array('posts' => array('type' => 'array', 'maxItems' => 10, 'items' => $post)),
            ),
        );
    }

    private static function output_schema($fields) {
        return array('type' => 'object', 'properties' => $fields, 'required' => array_keys($fields));
    }

    private static function spec() {
        $paths = array();
        $error = self::output_schema(array_fill_keys(array('code', 'message', 'hint'), array('type' => 'string')));
        foreach (self::operations() as $name => $operation) {
            $params = array();
            foreach ($operation['inputs'] as $key => $schema) {
                $params[] = array('name' => $key, 'in' => 'query', 'description' => 'Maximum posts to return.', 'schema' => $schema);
            }
            $paths[$operation['path']]['get'] = array(
                'operationId' => $name, 'description' => $operation['description'], 'parameters' => $params,
                'responses' => array(
                    '200' => array('description' => 'Public data', 'content' => array('application/json' => array(
                        'schema' => self::output_schema($operation['outputs']),
                    ))),
                    '429' => array(
                        'description' => 'Shared public API and MCP request limit reached. Wait before retrying.',
                        'headers' => array('Retry-After' => array('description' => 'Seconds until retry.', 'schema' => array('type' => 'integer'))),
                        'content' => array('application/json' => array('schema' => $error)),
                    ),
                    'default' => array('description' => 'Request error and correction', 'content' => array('application/json' => array('schema' => $error))),
                ),
            );
        }
        return array(
            'openapi' => '3.1.0', 'info' => array('title' => get_bloginfo('name') . ' public API', 'version' => '1.0.0'),
            'servers' => array(array('url' => untrailingslashit(home_url('/')))),
            'externalDocs' => array('url' => home_url(self::DOCS)), 'security' => array(), 'paths' => $paths,
        );
    }

    private static function rpc_error($code, $message, $id = null, $status = 400) {
        return array($status, array('jsonrpc' => '2.0', 'id' => $id, 'error' => array(
            'code' => $code, 'message' => $message, 'data' => array('documentation' => home_url(self::DOCS)),
        )));
    }

    private function serve_mcp($method) {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? filter_var(wp_unslash($_SERVER['HTTP_ORIGIN']), FILTER_VALIDATE_URL) : null;
        $version = isset($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_MCP_PROTOCOL_VERSION'])) : null;
        $mime = isset($_SERVER['CONTENT_TYPE']) ? sanitize_text_field(wp_unslash($_SERVER['CONTENT_TYPE'])) : '';
        $home = wp_parse_url(home_url('/'));
        $expected = $home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '');
        if ($origin !== null && (!is_string($origin) || strcasecmp($origin, $expected) !== 0)) {
            // Compare the exact origin. Sanitizing a malformed origin into a valid one is unsafe.
            list($status, $body) = self::rpc_error(-32600, 'Origin not allowed.', null, 403);
        } elseif ($method !== 'POST') {
            // Stateless Streamable HTTP supports JSON replies only, without a server-initiated SSE stream.
            header('Allow: POST');
            list($status, $body) = self::rpc_error(-32600, 'Send a JSON-RPC request by POST.', null, 405);
        } elseif ($version !== null && !in_array($version, self::VERSIONS, true)) {
            list($status, $body) = self::rpc_error(-32600, 'Unsupported MCP protocol version.');
        } elseif (strtolower(trim(explode(';', $mime)[0])) !== 'application/json') {
            list($status, $body) = self::rpc_error(-32600, 'Use Content-Type application/json.', null, 415);
        } else {
            AISEO_Public_Rate_Limit::enforce(true);
            // Read one bounded JSON-RPC message. No files, sessions, writes or privileged operations.
            $input = file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
            list($status, $body) = self::rpc($input);
        }
        if ($status === 202) {
            status_header(202);
            exit;
        }
        wp_send_json($body, $status);
    }

    public static function rpc($input) {
        if (!self::enabled()) {
            return self::rpc_error(-32601, 'Unavailable.', null, 404);
        }
        if (!is_string($input) || strlen($input) > self::MAX_BODY) {
            return self::rpc_error(-32600, 'Maximum message size is 16 KiB.', null, 413);
        }
        $request = json_decode($input, false, 16);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return self::rpc_error(-32700, 'Invalid JSON.');
        }
        if (!is_object($request) || ($request->jsonrpc ?? '') !== '2.0' || !is_string($request->method ?? null)
            || $request->method === '' || (property_exists($request, 'params') && !is_object($request->params))) {
            return self::rpc_error(-32600, 'Expected one JSON-RPC 2.0 request.');
        }
        if (!property_exists($request, 'id')) {
            return array(202, null);
        }
        $id = $request->id;
        if (!is_string($id) && !is_int($id)) {
            return self::rpc_error(-32600, 'Use a string or integer request ID.');
        }
        $params = $request->params ?? new stdClass();
        $operations = self::operations();
        switch ($request->method) {
            case 'initialize':
                if (!is_string($params->protocolVersion ?? null)) {
                    return self::rpc_error(-32602, 'Supply a protocolVersion.', $id, 200);
                }
                $result = array(
                    'protocolVersion' => in_array($params->protocolVersion, self::VERSIONS, true) ? $params->protocolVersion : self::VERSIONS[0],
                    'serverInfo' => array('name' => 'praison-seo-public', 'version' => '1.0.0'),
                    'capabilities' => array('tools' => array('listChanged' => false)),
                );
                break;
            case 'ping':
                $result = new stdClass();
                break;
            case 'tools/list':
                $result = array('tools' => array());
                foreach ($operations as $name => $operation) {
                    $result['tools'][] = array(
                        'name' => $name, 'description' => $operation['description'],
                        'inputSchema' => array('type' => 'object', 'properties' => (object) $operation['inputs'], 'additionalProperties' => false),
                        'outputSchema' => self::output_schema($operation['outputs']),
                        'annotations' => array('readOnlyHint' => true, 'openWorldHint' => false),
                    );
                }
                break;
            case 'tools/call':
                $name = $params->name ?? '';
                if (!is_string($name) || !isset($operations[$name])
                    || (property_exists($params, 'arguments') && !is_object($params->arguments))) {
                    return self::rpc_error(-32602, 'Choose a tool from tools/list and supply an arguments object.', $id, 200);
                }
                $args = (array) ($params->arguments ?? array());
                $limit = $args['limit'] ?? 5;
                if (array_diff_key($args, $operations[$name]['inputs']) || !is_int($limit)
                    || (array_key_exists('limit', $args) && $args['limit'] === null) || $limit < 1 || $limit > 10) {
                    return self::rpc_error(-32602, 'Check the tool input schema and limit range.', $id, 200);
                }
                list($status, $data) = self::get($operations[$name]['path'], (string) $limit);
                if ($status !== 200) {
                    return self::rpc_error(-32603, 'Operation unavailable.', $id, 200);
                }
                $result = array('content' => array(array('type' => 'text', 'text' => wp_json_encode($data))), 'structuredContent' => $data);
                break;
            default:
                return self::rpc_error(-32601, 'Method not found. Use tools/list.', $id, 200);
        }
        return array(200, array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result));
    }

    private function docs() {
        $title = get_bloginfo('name') . ' public API and MCP server';
        $posts = home_url(self::ROOT . 'posts?limit=3');
        ?>
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php echo esc_html($title); ?></title>
            <link rel="canonical" href="<?php echo esc_url(home_url(self::DOCS)); ?>">
            <link rel="service-desc" type="application/vnd.oai.openapi+json" href="<?php echo esc_url(home_url(self::SPEC)); ?>">
            <style>body{font:1.1rem/1.6 system-ui,sans-serif;max-width:44rem;margin:3rem auto;padding:0 1rem;overflow-wrap:anywhere}pre{padding:1rem;background:#edf2f6;white-space:pre-wrap}a{color:#1259ad}h1,h2{line-height:1.2}</style>
        </head>
        <body><main>
            <a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html(get_bloginfo('name')); ?></a>
            <h1><?php echo esc_html($title); ?></h1>
            <p>Authentication is unnecessary. These read-only endpoints require no API key. Never send credentials.</p>
            <h2>Explore the API</h2>
            <p><a href="<?php echo esc_url(home_url(self::SPEC)); ?>">OpenAPI 3.1 specification</a> ·
                <a href="<?php echo esc_url(home_url(self::ROOT)); ?>">GET site resource links</a></p>
            <p><a href="<?php echo esc_url($posts); ?>">GET recent posts</a> returns public titles and canonical links.
                Set <code>limit</code> to 1–10 (default 5). Filtering the 30 newest candidates may yield fewer posts.</p>
            <pre><code>curl -i '<?php echo esc_url($posts); ?>'</code></pre>
            <details><summary>Test from a WordPress installation with WP-CLI</summary>
                <p>From the WordPress directory, resolve the site URL and fetch the same public data.</p>
                <pre><code>site=$(wp option get home)
curl -i "$site/api/praison-seo/v1/posts?limit=3"</code></pre>
            </details>
            <details><summary>How do I fix an error?</summary>
                <p>Read the JSON <code>code</code>, <code>message</code> and <code>hint</code>.
                    Check the limit for HTTP 400, path for 404 and request method for 405.</p>
            </details>
            <h2 id="rate-limits">Rate limits</h2>
            <p>The JSON API and MCP tools share a limit of 60 requests per minute per network address or IPv6 prefix.
                On HTTP 429, wait the number of seconds shown in <code>Retry-After</code> before retrying.</p>
            <h2 id="deprecation-policy">Versioning and deprecation policy</h2>
            <p>Use the <code>/v1/</code> routes and ignore unfamiliar response fields. Breaking changes use a new major path.
                Check this guide for retirement notices and migration instructions before switching versions.
                No retirement date is set for v1.</p>
            <h2>Connect an MCP client</h2>
            <p>Choose Streamable HTTP and use <code><?php echo esc_url(home_url(self::MCP)); ?></code>.
                Send one JSON-RPC message per POST (maximum 16 KiB). Replies use JSON. No sessions or standalone event streams.</p>
            <details><summary>Try the initialization request</summary>
                <pre><code>curl '<?php echo esc_url(home_url(self::MCP)); ?>' \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"example","version":"1"}}}'</code></pre>
                <p>Send the agreed version in <code>MCP-Protocol-Version</code> on subsequent requests.
                    Send <code>notifications/initialized</code>, then <code>tools/list</code>.
                    Use <code>tools/call</code> with <code>getSiteResources</code> or <code>listRecentPosts</code>.</p>
            </details>
        </main></body></html>
        <?php
    }
}
