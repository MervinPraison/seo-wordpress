<?php
/**
 * Praison AI SEO — Security, WP 7.x & Contract QA Suite
 *
 * Run via:
 *   wp --path="$HOME/Sites/localhost/wordpress" eval-file \
 *     /Users/praison/wordpress-plugins/plugins/seo-wordpress/tests/security-and-contract-test.php
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
	fwrite(STDERR, "Must be run via WP-CLI eval-file.\n");
	exit(1);
}

$plugin_dir = defined('AISEO_PLUGIN_DIR')
	? rtrim(AISEO_PLUGIN_DIR, '/\\')
	: dirname(__DIR__);

$results = array();
$failures = array();

/**
 * Record a test check result.
 *
 * @param string $section Category name.
 * @param string $name    Check description.
 * @param bool   $passed  Pass/fail boolean.
 * @param string $detail  Optional details or file:line references.
 */
$record = function ($section, $name, $passed, $detail = '') use (&$results, &$failures) {
	$entry = array(
		'section' => $section,
		'name'    => $name,
		'passed'  => (bool) $passed,
		'detail'  => (string) $detail,
	);
	$results[] = $entry;
	if (!$passed) {
		$failures[] = $entry;
	}
};

/**
 * Helper to recursively list files matching an extension under a directory.
 *
 * @param string $dir Directory path.
 * @param string $ext Extension without leading dot.
 * @return array
 */
$list_files = function ($dir, $ext) {
	$out = array();
	if (!is_dir($dir)) {
		return $out;
	}
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
	);
	foreach ($it as $file) {
		if ($file->isFile() && strtolower($file->getExtension()) === strtolower($ext)) {
			$out[] = $file->getPathname();
		}
	}
	sort($out);
	return $out;
};

/**
 * Helper to return relative path from plugin root.
 *
 * @param string $path Absolute file path.
 * @return string
 */
$rel_path = function ($path) use ($plugin_dir) {
	$prefix = rtrim($plugin_dir, '/\\') . DIRECTORY_SEPARATOR;
	if (strpos($path, $prefix) === 0) {
		return substr($path, strlen($prefix));
	}
	return $path;
};

/**
 * Capture boot-time Gutenberg score persistence hooks BEFORE the test harness instantiates any classes.
 */
$boot_save_post_score_hook = has_action('save_post', array('AISEO_Analysis', 'handle_save_post'));
$boot_rest_score_init_hook = has_action('rest_api_init', array('AISEO_Analysis', 'register_rest_score_hooks'));

/**
 * Ensure admin-only AJAX classes are loaded in WP-CLI context (matching is_admin() boot).
 */
if (!defined('AISEO_ADMIN_LOADED') && file_exists($plugin_dir . '/admin/class-aiseo-admin.php')) {
	require_once $plugin_dir . '/admin/class-aiseo-admin.php';
	if (class_exists('AISEO_Admin')) {
		define('AISEO_ADMIN_LOADED', true);
		new AISEO_Admin();
	}
}
if (!has_action('wp_ajax_aiseo_metabox_generate_title') && class_exists('AISEO_Metabox')) {
	$aiseo_test_metabox = new AISEO_Metabox();
	$aiseo_test_metabox->init();
}
if (!has_action('wp_ajax_aiseo_image_generate_alt') && class_exists('AISEO_Image_SEO')) {
	(new AISEO_Image_SEO())->init_admin();
}
if (!has_action('wp_ajax_aiseo_generate_term_seo') && class_exists('AISEO_Taxonomy_SEO')) {
	$aiseo_test_tax = new AISEO_Taxonomy_SEO();
	$aiseo_test_tax->init();
}

// =========================================================================
// 1. AJAX & METHOD CONTRACT INTEGRITY TEST
// =========================================================================

$js_files = array_merge(
	$list_files($plugin_dir . '/admin/js', 'js'),
	$list_files($plugin_dir . '/js', 'js')
);

$discovered_actions = array();
foreach ($js_files as $js_file) {
	$lines = file($js_file);
	if (!is_array($lines)) {
		continue;
	}
	foreach ($lines as $idx => $line) {
		$line_no = $idx + 1;
		// Match action: 'aiseo_...' / action: "aiseo_..."
		if (preg_match_all("/action\s*:\s*['\"](aiseo_[a-z0-9_]+)['\"]/", $line, $m)) {
			foreach ($m[1] as $act) {
				// Expand known dynamic field concatenations like 'aiseo_generate_' + field
				if ($act === 'aiseo_generate_' || $act === 'aiseo_metabox_generate_') {
					foreach (array('title', 'description', 'keyword') as $suffix_field) {
						$discovered_actions[$act . $suffix_field][] = $rel_path($js_file) . ':' . $line_no . ' (dynamic)';
					}
					continue;
				}
				if (substr($act, -1) === '_') {
					continue;
				}
				$discovered_actions[$act][] = $rel_path($js_file) . ':' . $line_no;
			}
		}
		// Match action=aiseo_...
		if (preg_match_all("/action=(aiseo_[a-z0-9_]+)/", $line, $m2)) {
			foreach ($m2[1] as $act) {
				if (substr($act, -1) === '_') {
					continue;
				}
				$discovered_actions[$act][] = $rel_path($js_file) . ':' . $line_no;
			}
		}
		// Match append('action', 'aiseo_...')
		if (preg_match_all("/append\(\s*['\"]action['\"]\s*,\s*['\"](aiseo_[a-z0-9_]+)['\"]/", $line, $m3)) {
			foreach ($m3[1] as $act) {
				if ($act === 'aiseo_generate_' || $act === 'aiseo_metabox_generate_') {
					foreach (array('title', 'description', 'keyword') as $suffix_field) {
						$discovered_actions[$act . $suffix_field][] = $rel_path($js_file) . ':' . $line_no . ' (dynamic)';
					}
					continue;
				}
				if (substr($act, -1) === '_') {
					continue;
				}
				$discovered_actions[$act][] = $rel_path($js_file) . ':' . $line_no;
			}
		}
	}
}
ksort($discovered_actions);

$missing_hooks = array();
$uncallable_hooks = array();

foreach ($discovered_actions as $action => $locations) {
	$hook_name = 'wp_ajax_' . $action;
	if (!has_action($hook_name)) {
		$missing_hooks[] = $action . ' (referenced at ' . implode(', ', array_unique($locations)) . ')';
		continue;
	}
	$hook_obj = isset($GLOBALS['wp_filter'][$hook_name]) ? $GLOBALS['wp_filter'][$hook_name] : null;
	$any_callable = false;
	$bad_cbs = array();
	if ($hook_obj instanceof WP_Hook && !empty($hook_obj->callbacks)) {
		foreach ($hook_obj->callbacks as $prio => $cbs) {
			foreach ($cbs as $cb_entry) {
				$fn = isset($cb_entry['function']) ? $cb_entry['function'] : null;
				if (is_callable($fn)) {
					$any_callable = true;
				} else {
					if (is_array($fn) && count($fn) === 2) {
						$cls = is_object($fn[0]) ? get_class($fn[0]) : (string) $fn[0];
						$bad_cbs[] = $cls . '::' . (string) $fn[1];
					} else {
						$bad_cbs[] = is_scalar($fn) ? (string) $fn : gettype($fn);
					}
				}
			}
		}
	}
	if (!$any_callable || !empty($bad_cbs)) {
		$uncallable_hooks[] = $hook_name . ' -> ' . implode(', ', $bad_cbs) . ' (from ' . implode(', ', array_unique($locations)) . ')';
	}
}

$record(
	'1. AJAX & Contract',
	'All JS AJAX actions registered via wp_ajax_* (' . count($discovered_actions) . ' unique actions)',
	empty($missing_hooks),
	empty($missing_hooks) ? 'All ' . count($discovered_actions) . ' actions registered' : 'Missing: ' . implode(' | ', $missing_hooks)
);

$record(
	'1. AJAX & Contract',
	'All JS AJAX action callbacks are is_callable()',
	empty($uncallable_hooks),
	empty($uncallable_hooks) ? 'All callbacks callable' : 'Uncallable: ' . implode(' | ', $uncallable_hooks)
);

// Also inspect EVERY registered wp_ajax_aiseo_* hook in $GLOBALS['wp_filter'] for dead methods.
$dead_registered_hooks = array();
$total_aiseo_ajax_hooks = 0;
foreach ($GLOBALS['wp_filter'] as $hook_name => $hook_obj) {
	if (strpos($hook_name, 'wp_ajax_aiseo_') !== 0) {
		continue;
	}
	$total_aiseo_ajax_hooks++;
	if ($hook_obj instanceof WP_Hook && !empty($hook_obj->callbacks)) {
		foreach ($hook_obj->callbacks as $prio => $cbs) {
			foreach ($cbs as $cb_entry) {
				$fn = isset($cb_entry['function']) ? $cb_entry['function'] : null;
				if (!is_callable($fn)) {
					$desc = (is_array($fn) && count($fn) === 2)
						? ((is_object($fn[0]) ? get_class($fn[0]) : (string) $fn[0]) . '::' . (string) $fn[1])
						: (is_scalar($fn) ? (string) $fn : gettype($fn));
					$dead_registered_hooks[] = $hook_name . ' -> ' . $desc;
				}
			}
		}
	}
}

$record(
	'1. AJAX & Contract',
	'All registered wp_ajax_aiseo_* hooks have callable handlers (' . $total_aiseo_ajax_hooks . ' hooks)',
	empty($dead_registered_hooks),
	empty($dead_registered_hooks) ? '0 dead hooks' : 'Dead hooks: ' . implode(' | ', $dead_registered_hooks)
);

// Check all `new AISEO_*` class instantiations and `$var->method(` calls for known class variables.
$php_files = array_merge(
	array($plugin_dir . '/seo-wordpress.php'),
	$list_files($plugin_dir . '/includes', 'php'),
	$list_files($plugin_dir . '/admin', 'php')
);

$undefined_classes = array();
$undefined_methods = array();

foreach ($php_files as $php_file) {
	$content = file_get_contents($php_file);
	if (!is_string($content)) {
		continue;
	}
	$lines = explode("\n", $content);
	$rel = $rel_path($php_file);

	// Track per-function variable -> class mapping for `$var = new AISEO_*`
	$var_classes = array();

	foreach ($lines as $idx => $line) {
		$line_no = $idx + 1;
		$trimmed = trim($line);
		// Skip single-line comments
		if (strpos($trimmed, '//') === 0 || strpos($trimmed, '*') === 0 || strpos($trimmed, '/*') === 0) {
			continue;
		}
		// Reset scope approximation on new function definition
		if (preg_match('/\bfunction\s+[a-zA-Z0-9_]+\s*\(/', $line)) {
			$var_classes = array();
		}

		// Check `new AISEO_ClassName`
		if (preg_match_all('/\bnew\s+(AISEO_[A-Za-z0-9_]+)\b/', $line, $cm)) {
			foreach ($cm[1] as $cls) {
				if (!class_exists($cls)) {
					$undefined_classes[] = $cls . ' at ' . $rel . ':' . $line_no;
				}
			}
		}

		// Track `$var = new AISEO_ClassName`
		if (preg_match('/\$([a-zA-Z_][a-zA-Z0-9_]*)\s*=\s*new\s+(AISEO_[A-Za-z0-9_]+)\b/', $line, $vm)) {
			$var_classes[$vm[1]] = $vm[2];
		}

		// Check static calls `AISEO_ClassName::method(`
		if (preg_match_all('/\b(AISEO_[A-Za-z0-9_]+)::([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $line, $sm, PREG_SET_ORDER)) {
			foreach ($sm as $match) {
				$cls = $match[1];
				$method = $match[2];
				if (!class_exists($cls)) {
					$undefined_classes[] = $cls . ' at ' . $rel . ':' . $line_no;
				} elseif (!method_exists($cls, $method)) {
					$undefined_methods[] = $cls . '::' . $method . '() at ' . $rel . ':' . $line_no;
				}
			}
		}

		// Check `(new AISEO_ClassName())->method(`
		if (preg_match_all('/\(\s*new\s+(AISEO_[A-Za-z0-9_]+)\s*\([^)]*\)\s*\)->([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $line, $im, PREG_SET_ORDER)) {
			foreach ($im as $match) {
				$cls = $match[1];
				$method = $match[2];
				if (class_exists($cls) && !method_exists($cls, $method)) {
					$undefined_methods[] = $cls . '->' . $method . '() at ' . $rel . ':' . $line_no;
				}
			}
		}

		// Check `$var->method(` for tracked variables (including $api, $exporter, etc.)
		$prev_context = ($idx > 0 ? $lines[$idx - 1] : '') . "\n" . ($idx > 1 ? $lines[$idx - 2] : '');
		if (!empty($var_classes) && preg_match_all('/\$([a-zA-Z_][a-zA-Z0-9_]*)->([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $line, $mm, PREG_SET_ORDER)) {
			foreach ($mm as $match) {
				$var = $match[1];
				$method = $match[2];
				if (isset($var_classes[$var])) {
					$cls = $var_classes[$var];
					if (class_exists($cls) && !method_exists($cls, $method)) {
						// Skip calls explicitly guarded by method_exists(..., 'method')
						if (preg_match('/method_exists\s*\([^)]*[\'"]' . preg_quote($method, '/') . '[\'"]/', $prev_context . "\n" . $line)) {
							continue;
						}
						$undefined_methods[] = '$' . $var . ' (' . $cls . ')->' . $method . '() at ' . $rel . ':' . $line_no;
					}
				}
			}
		}
		// Also check $this->api->method( and $api->method( and $exporter->method(
		if (preg_match_all('/(?:\$this->api|\$api)->([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $line, $am)) {
			foreach ($am[1] as $method) {
				if (!method_exists('AISEO_API', $method) && !preg_match('/method_exists\s*\([^)]*[\'"]' . preg_quote($method, '/') . '[\'"]/', $prev_context . "\n" . $line)) {
					$undefined_methods[] = 'AISEO_API->' . $method . '() at ' . $rel . ':' . $line_no;
				}
			}
		}
		if (preg_match_all('/\$exporter->([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $line, $em)) {
			foreach ($em[1] as $method) {
				if (!method_exists('AISEO_Import_Export', $method) && !preg_match('/method_exists\s*\([^)]*[\'"]' . preg_quote($method, '/') . '[\'"]/', $prev_context . "\n" . $line)) {
					$undefined_methods[] = 'AISEO_Import_Export->' . $method . '() at ' . $rel . ':' . $line_no;
				}
			}
		}
	}
}

$undefined_classes = array_values(array_unique($undefined_classes));
$undefined_methods = array_values(array_unique($undefined_methods));

$record(
	'1. AJAX & Contract',
	'All `new AISEO_*` and `AISEO_*::` classes exist via autoloader',
	empty($undefined_classes),
	empty($undefined_classes) ? '0 undefined AISEO_* classes' : implode(' | ', $undefined_classes)
);

$record(
	'1. AJAX & Contract',
	'All tracked `AISEO_*` instance & static method calls exist',
	empty($undefined_methods),
	empty($undefined_methods) ? '0 undefined methods' : implode(' | ', $undefined_methods)
);

// =========================================================================
// 2. ADVERSARIAL SECURITY TESTS (LIVE WP-CLI)
// =========================================================================

// --- 2a. SSRF (P0-02) ---
$ssrf_urls = array(
	'http://127.0.0.1/admin',
	'http://169.254.169.254/latest/meta-data/',
	'http://[::1]/',
	'file:///etc/passwd',
	'ftp://example.com',
);

$orig_competitors = get_option('aiseo_competitors', '__AISEO_MISSING__');
$orig_backlinks   = get_option('aiseo_backlinks', '__AISEO_MISSING__');

try {
	$comp = new AISEO_Competitor();
	$comp_ssrf_failures = array();
	foreach ($ssrf_urls as $bad_url) {
		$res = $comp->add_competitor($bad_url, 'SSRF Test');
		if (!is_wp_error($res)) {
			$comp_ssrf_failures[] = $bad_url . ' returned ' . wp_json_encode($res);
		}
	}
	$record(
		'2. Security (P0-02 SSRF)',
		'AISEO_Competitor::add_competitor() rejects all 5 SSRF/unsafe URLs',
		empty($comp_ssrf_failures),
		empty($comp_ssrf_failures) ? 'All 5 rejected with WP_Error' : implode(' | ', $comp_ssrf_failures)
	);

	$bl = new AISEO_Backlink();
	$bl_ssrf_failures = array();
	foreach ($ssrf_urls as $bad_url) {
		$res1 = $bl->add_backlink($bad_url, 'https://example.com/target');
		if (!is_wp_error($res1)) {
			$bl_ssrf_failures[] = 'source=' . $bad_url . ' accepted';
		}
		$res2 = $bl->add_backlink('https://example.com/source', $bad_url);
		if (!is_wp_error($res2)) {
			$bl_ssrf_failures[] = 'target=' . $bad_url . ' accepted';
		}
	}
	$record(
		'2. Security (P0-02 SSRF)',
		'AISEO_Backlink::add_backlink() rejects all 5 SSRF/unsafe URLs (source & target)',
		empty($bl_ssrf_failures),
		empty($bl_ssrf_failures) ? 'All 10 checks rejected with WP_Error' : implode(' | ', $bl_ssrf_failures)
	);
} finally {
	if ($orig_competitors === '__AISEO_MISSING__') {
		delete_option('aiseo_competitors');
	} else {
		update_option('aiseo_competitors', $orig_competitors);
	}
	if ($orig_backlinks === '__AISEO_MISSING__') {
		delete_option('aiseo_backlinks');
	} else {
		update_option('aiseo_backlinks', $orig_backlinks);
	}
}

$redirects_seen = array();
$redirect_to = '/final';
$mock_redirect_response = static function ($response, $args, $url) use (&$redirects_seen, &$redirect_to) {
	$redirects_seen[$url] = $args['redirection'];
	$is_redirect = $url === 'https://1.1.1.1/start';
	return array(
		'headers' => $is_redirect ? array('location' => $redirect_to) : array(),
		'response' => array('code' => $is_redirect ? 302 : 200),
	);
};
add_filter('pre_http_request', $mock_redirect_response, 10, 3);
try {
	$allowed_response = AISEO_Helpers::get_public_http_page('https://1.1.1.1/start', array());
	$allowed_redirect = wp_remote_retrieve_response_code($allowed_response) === 200
		&& $redirects_seen === array('https://1.1.1.1/start' => 0, 'https://1.1.1.1/final' => 0);
	$redirects_seen = array();
	$redirect_to = '//169.254.169.254/private';
	$blocked_response = AISEO_Helpers::get_public_http_page('https://1.1.1.1/start', array());
	$blocked_redirect = is_wp_error($blocked_response) && $blocked_response->get_error_code() === 'invalid_url'
		&& $redirects_seen === array('https://1.1.1.1/start' => 0);
	$record('2. Security (P0-02 SSRF)', 'Monitoring follows public redirects and rejects link-local destinations before transport', $allowed_redirect && $blocked_redirect);
} finally {
	remove_filter('pre_http_request', $mock_redirect_response, 10);
}

// --- 2b. Vision LFI / Path Traversal (P0-03) ---
$api = new AISEO_API();
$ref_prepare = new ReflectionMethod('AISEO_API', 'prepare_image_for_vision');
$ref_resolve = new ReflectionMethod('AISEO_API', 'resolve_local_upload_image');
if (PHP_VERSION_ID < 80100) {
	$ref_prepare->setAccessible(true);
	$ref_resolve->setAccessible(true);
}

$upload_dir = wp_upload_dir();
$tmp_txt_file = trailingslashit($upload_dir['basedir']) . 'aiseo-qa-test-' . wp_generate_password(8, false) . '.txt';
$tmp_php_file = trailingslashit($upload_dir['basedir']) . 'aiseo-qa-test-' . wp_generate_password(8, false) . '.php';
$tmp_txt_url  = trailingslashit($upload_dir['baseurl']) . basename($tmp_txt_file);
$tmp_php_url  = trailingslashit($upload_dir['baseurl']) . basename($tmp_php_file);

file_put_contents($tmp_txt_file, 'plain text secret');
file_put_contents($tmp_php_file, '<?php echo "nope";');

try {
	$lfi_urls = array(
		'traversal_wp_config' => home_url('/wp-content/uploads/../../wp-config.php'),
		'localhost_index_php' => 'http://localhost/wp-content/uploads/../index.php',
		'uploads_real_txt'    => $tmp_txt_url,
		'uploads_real_php'    => $tmp_php_url,
		'uploads_missing_txt' => trailingslashit($upload_dir['baseurl']) . 'nonexistent-secret.txt',
		'uploads_missing_php' => trailingslashit($upload_dir['baseurl']) . 'nonexistent-shell.php',
	);

	$prepare_lfi_failures = array();
	$resolve_lfi_failures = array();

	foreach ($lfi_urls as $label => $url) {
		$r1 = $ref_prepare->invoke($api, $url);
		if (!is_wp_error($r1)) {
			$prepare_lfi_failures[] = $label . ' (' . $url . ') returned non-WP_Error';
		}
		$r2 = $ref_resolve->invoke($api, $url);
		if (!is_wp_error($r2)) {
			$resolve_lfi_failures[] = $label . ' (' . $url . ') returned non-WP_Error';
		}
	}

	$record(
		'2. Security (P0-03 LFI)',
		'AISEO_API::prepare_image_for_vision() blocks traversal & .txt/.php URLs',
		empty($prepare_lfi_failures),
		empty($prepare_lfi_failures) ? 'All 6 payloads rejected with WP_Error' : implode(' | ', $prepare_lfi_failures)
	);

	$record(
		'2. Security (P0-03 LFI)',
		'AISEO_API::resolve_local_upload_image() blocks traversal & .txt/.php URLs',
		empty($resolve_lfi_failures),
		empty($resolve_lfi_failures) ? 'All 6 payloads rejected with WP_Error' : implode(' | ', $resolve_lfi_failures)
	);
} finally {
	if (file_exists($tmp_txt_file)) {
		@unlink($tmp_txt_file);
	}
	if (file_exists($tmp_php_file)) {
		@unlink($tmp_php_file);
	}
}

// --- 2c. REST Permission Matrix (P0-02) ---
$orig_user_id = get_current_user_id();
$temp_users = array();
$temp_posts = array();

try {
	$suffix = strtolower(wp_generate_password(6, false));
	$sub_id = wp_insert_user(array(
		'user_login' => 'aiseo_qa_sub_' . $suffix,
		'user_pass'  => wp_generate_password(16, true),
		'user_email' => 'aiseo_qa_sub_' . $suffix . '@example.test',
		'role'       => 'subscriber',
	));
	if (!is_wp_error($sub_id)) {
		$temp_users[] = $sub_id;
	}

	$contrib_id = wp_insert_user(array(
		'user_login' => 'aiseo_qa_contrib_' . $suffix,
		'user_pass'  => wp_generate_password(16, true),
		'user_email' => 'aiseo_qa_contrib_' . $suffix . '@example.test',
		'role'       => 'contributor',
	));
	if (!is_wp_error($contrib_id)) {
		$temp_users[] = $contrib_id;
	}

	$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
	$admin_id = !empty($admins) ? (int) $admins[0] : 0;
	if (!$admin_id) {
		$admin_id = wp_insert_user(array(
			'user_login' => 'aiseo_qa_admin_' . $suffix,
			'user_pass'  => wp_generate_password(16, true),
			'user_email' => 'aiseo_qa_admin_' . $suffix . '@example.test',
			'role'       => 'administrator',
		));
		if (!is_wp_error($admin_id)) {
			$temp_users[] = $admin_id;
		}
	}

	// Ensure REST server is initialized
	rest_get_server();

	// Supply required params so WP REST runs permission_callback (not 400 missing_callback_param).
	// Use SSRF-blocked localhost URLs for /backlink/add & /competitor/add so Admin passes permission check
	// and hits URL validation without mutating stored options.
	$rest_routes = array(
		array('POST', '/aiseo/v1/backlink/add', array('source_url' => 'http://127.0.0.1/qa', 'target_url' => 'http://127.0.0.1/qa2')),
		array('POST', '/aiseo/v1/backlink/check/test_id', array()),
		array('POST', '/aiseo/v1/rank/track', array('keyword' => 'aiseo qa perm test')),
		array('POST', '/aiseo/v1/competitor/add', array('url' => 'http://127.0.0.1/qa')),
	);

	// Also check if hyphenated test-id route matches or returns 404 due to regex (?P<id>[a-zA-Z0-9_]+)
	wp_set_current_user($admin_id);
	$hyphen_req = new WP_REST_Request('POST', '/aiseo/v1/backlink/check/test-id');
	$hyphen_res = rest_do_request($hyphen_req);
	$hyphen_status = $hyphen_res->get_status();

	$roles_matrix = array(
		'logged_out'  => 0,
		'subscriber'  => $sub_id,
		'contributor' => $contrib_id,
		'admin'       => $admin_id,
	);

	$matrix_failures = array();
	$matrix_summary  = array();

	foreach ($rest_routes as $route_spec) {
		list($method, $route, $params) = $route_spec;
		$row = array();
		foreach ($roles_matrix as $role_label => $uid) {
			wp_set_current_user((int) $uid);
			$req = new WP_REST_Request($method, $route);
			foreach ($params as $k => $v) {
				$req->set_param($k, $v);
			}
			$res = rest_do_request($req);
			$status = (int) $res->get_status();
			$row[] = $role_label . '=' . $status;

			if ($role_label === 'admin') {
				if (in_array($status, array(401, 403), true)) {
					$matrix_failures[] = "$method $route as admin returned $status";
				}
			} else {
				if (!in_array($status, array(401, 403), true)) {
					$matrix_failures[] = "$method $route as $role_label returned $status (expected 401/403)";
				}
			}
		}
		$matrix_summary[] = $route . ' [' . implode(', ', $row) . ']';
	}

	$record(
		'2. Security (P0-02 REST)',
		'REST permission matrix denies anon/Subscriber/Contributor (401/403) and allows Admin',
		empty($matrix_failures),
		empty($matrix_failures)
			? implode('; ', $matrix_summary) . ' (note: /backlink/check/test-id returns ' . $hyphen_status . ' because route regex is [a-zA-Z0-9_]+)'
			: implode(' | ', $matrix_failures)
	);

	// --- 2d. Post Creator Privilege Escalation (P0-04) ---
	wp_set_current_user((int) $contrib_id);
	$creator = new AISEO_Post_Creator();
	$priv_failures = array();
	foreach (array('publish', 'future', 'private') as $disallowed_status) {
		$res = $creator->create_post(array(
			'topic'       => 'QA Privilege Escalation Check',
			'title'       => 'QA Privilege Escalation Check',
			'post_status' => $disallowed_status,
		));
		if (!is_wp_error($res)) {
			if (is_array($res) && !empty($res['post_id'])) {
				$temp_posts[] = (int) $res['post_id'];
			}
			$priv_failures[] = "status=$disallowed_status allowed (not WP_Error)";
		} else {
			$err_data = $res->get_error_data();
			$err_status = is_array($err_data) && isset($err_data['status']) ? (int) $err_data['status'] : 0;
			if ($err_status !== 403) {
				$priv_failures[] = "status=$disallowed_status returned WP_Error({$res->get_error_code()}) with HTTP status=$err_status instead of 403";
			}
		}
	}

	$record(
		'2. Security (P0-04 PrivEsc)',
		'AISEO_Post_Creator::create_post() blocks Contributor from publish/future/private with 403 WP_Error',
		empty($priv_failures),
		empty($priv_failures) ? 'All 3 statuses rejected with 403 WP_Error (rest_cannot_publish)' : implode(' | ', $priv_failures)
	);

	// --- 2e. Abilities API Canonical Key (P1-09) ---
	wp_set_current_user((int) $admin_id);
	$test_post_id = wp_insert_post(array(
		'post_title'   => 'AISEO QA Abilities Canonical Test',
		'post_content' => 'Temporary test content for AISEO QA.',
		'post_status'  => 'draft',
		'post_author'  => (int) $admin_id,
	), true);

	if (is_wp_error($test_post_id)) {
		$record('3. Contracts (P1-09 Abilities)', 'Abilities API get_post_seo() reads _aiseo_canonical_url', false, 'Failed to create temp post: ' . $test_post_id->get_error_message());
	} else {
		$temp_posts[] = (int) $test_post_id;
		$expected_canonical = 'https://example.com/canonical-qa-test/';
		update_post_meta($test_post_id, '_aiseo_canonical_url', $expected_canonical);
		delete_post_meta($test_post_id, '_aiseo_canonical');

		$abilities = new AISEO_Abilities();
		$seo_data = $abilities->get_post_seo(array('post_id' => $test_post_id));
		$got_canonical = (is_array($seo_data) && isset($seo_data['canonical'])) ? $seo_data['canonical'] : null;

		$record(
			'3. Contracts (P1-09 Abilities)',
			'AISEO_Abilities::get_post_seo() returns _aiseo_canonical_url value',
			$got_canonical === $expected_canonical,
			$got_canonical === $expected_canonical
				? 'Returned exact canonical: ' . $got_canonical
				: 'Expected ' . $expected_canonical . ', got ' . wp_json_encode($got_canonical)
		);
	}

	// --- 2f. Export JSON & CSV (P0-10) ---
	$exporter = new AISEO_Import_Export();
	$json_export = $exporter->export_to('json');
	$json_ok = is_array($json_export)
		&& !is_wp_error($json_export)
		&& array_key_exists('posts', $json_export)
		&& is_array($json_export['posts'])
		&& array_key_exists('post_count', $json_export)
		&& array_key_exists('exported_at', $json_export)
		&& wp_json_encode($json_export) !== false;

	$record(
		'3. Contracts (P0-10 Export)',
		'AISEO_Import_Export::export_to("json") succeeds with valid JSON payload',
		$json_ok,
		$json_ok
			? 'post_count=' . (int) $json_export['post_count'] . ', keys=' . implode(',', array_keys($json_export))
			: 'Invalid JSON export: ' . (is_wp_error($json_export) ? $json_export->get_error_message() : gettype($json_export))
	);

	$csv_export = $exporter->export_to('csv');
	$csv_first_line = (is_array($csv_export) && isset($csv_export['csv']) && is_string($csv_export['csv']))
		? strtok($csv_export['csv'], "\n")
		: '';
	$csv_ok = is_array($csv_export)
		&& !is_wp_error($csv_export)
		&& isset($csv_export['format'], $csv_export['csv'], $csv_export['post_count'])
		&& $csv_export['format'] === 'csv'
		&& is_string($csv_export['csv'])
		&& stripos($csv_first_line, 'Post ID') !== false
		&& stripos($csv_first_line, 'Canonical URL') !== false;

	$record(
		'3. Contracts (P0-10 Export)',
		'AISEO_Import_Export::export_to("csv") succeeds with valid CSV payload',
		$csv_ok,
		$csv_ok
			? 'post_count=' . (int) $csv_export['post_count'] . ', header="' . trim($csv_first_line) . '", csv_bytes=' . strlen($csv_export['csv'])
			: 'Invalid CSV export: ' . (is_wp_error($csv_export) ? $csv_export->get_error_message() : 'header="' . trim($csv_first_line) . '"')
	);
} finally {
	foreach ($temp_posts as $pid) {
		wp_delete_post($pid, true);
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ($temp_users as $uid) {
		wp_delete_user($uid);
	}
	wp_set_current_user($orig_user_id);
}

// =========================================================================
// 4. WP 7.0 AI CLIENT (P0-05)
// =========================================================================

$connectors_url = AISEO_WP_AI::connectors_url();
$connectors_available = function_exists('wp_ai_client_prompt') || file_exists(ABSPATH . 'wp-admin/options-connectors.php');
$record(
	'4. WP 7.0 AI (P0-05)',
	'Connector settings URL follows WordPress availability on WP ' . get_bloginfo('version'),
	$connectors_available ? strpos($connectors_url, 'options-connectors.php') !== false : $connectors_url === '',
	'connectors_url=' . $connectors_url
);

// Verify memoization via Reflection on private static $ready_cache
$ref_cache = new ReflectionProperty('AISEO_WP_AI', 'ready_cache');
if (PHP_VERSION_ID < 80100) {
	$ref_cache->setAccessible(true);
}
AISEO_WP_AI::reset_cache();
$cache_before = $ref_cache->getValue();
$first_ready  = AISEO_WP_AI::is_ready();
$cache_after  = $ref_cache->getValue();
// Flip cached value to sentinel and prove is_ready() returns memoized value without recomputing
$sentinel = !$first_ready;
$ref_cache->setValue(null, $sentinel);
$memoized_val = AISEO_WP_AI::is_ready();
AISEO_WP_AI::reset_cache();

$memo_ok = ($cache_before === null) && is_bool($cache_after) && ($cache_after === $first_ready) && ($memoized_val === $sentinel);
$record(
	'4. WP 7.0 AI (P0-05)',
	'AISEO_WP_AI::is_ready() memoizes per-request result',
	$memo_ok,
	'before=' . var_export($cache_before, true) . ', first=' . var_export($first_ready, true) . ', memoized_sentinel_hit=' . var_export($memoized_val === $sentinel, true)
);

$has_helpers_ready = class_exists('AISEO_Helpers') && method_exists('AISEO_Helpers', 'is_ai_ready');
$record(
	'4. WP 7.0 AI (P0-05)',
	'AISEO_Helpers::is_ai_ready() exists and returns bool',
	$has_helpers_ready && is_bool(AISEO_Helpers::is_ai_ready()),
	$has_helpers_ready ? 'returns ' . var_export(AISEO_Helpers::is_ai_ready(), true) : 'Method missing'
);

// Inspect AISEO_API::make_structured_request, generate_alt_text, make_vision_request, and AISEO_Internal_Linking
// to verify ZERO hard OpenAI-key blocks before WP AI is attempted / checked.
$extract_method_body = function ($class, $method) {
	$rm = new ReflectionMethod($class, $method);
	$lines = file($rm->getFileName());
	$start = $rm->getStartLine() - 1;
	$end   = $rm->getEndLine();
	return array(
		'file' => $rm->getFileName(),
		'start' => $rm->getStartLine(),
		'body' => implode('', array_slice($lines, $start, $end - $start)),
	);
};

$wp_ai_audit_failures = array();

// 1) make_structured_request: AISEO_WP_AI::is_ready() must appear BEFORE resolve_api_key()
$m_struct = $extract_method_body('AISEO_API', 'make_structured_request');
$pos_wpai = strpos($m_struct['body'], 'AISEO_WP_AI::is_ready()');
$pos_key  = strpos($m_struct['body'], 'resolve_api_key()');
if ($pos_wpai === false || ($pos_key !== false && $pos_key < $pos_wpai)) {
	$wp_ai_audit_failures[] = 'AISEO_API::make_structured_request checks API key before WP AI (' . $rel_path($m_struct['file']) . ':' . $m_struct['start'] . ')';
}

// 2) generate_alt_text: must check AISEO_Helpers::is_ai_ready() (not hard get_api_key/resolve_api_key)
$m_alt = $extract_method_body('AISEO_API', 'generate_alt_text');
if (strpos($m_alt['body'], 'is_ai_ready()') === false || strpos($m_alt['body'], 'resolve_api_key()') !== false || strpos($m_alt['body'], 'get_api_key()') !== false) {
	$wp_ai_audit_failures[] = 'AISEO_API::generate_alt_text has hard OpenAI key check (' . $rel_path($m_alt['file']) . ':' . $m_alt['start'] . ')';
}

// 3) make_vision_request: AISEO_WP_AI::is_ready() must appear BEFORE resolve_api_key()
$m_vis = $extract_method_body('AISEO_API', 'make_vision_request');
$pos_wpai_v = strpos($m_vis['body'], 'AISEO_WP_AI::is_ready()');
$pos_key_v  = strpos($m_vis['body'], 'resolve_api_key()');
if ($pos_wpai_v === false || ($pos_key_v !== false && $pos_key_v < $pos_wpai_v)) {
	$wp_ai_audit_failures[] = 'AISEO_API::make_vision_request checks API key before WP AI (' . $rel_path($m_vis['file']) . ':' . $m_vis['start'] . ')';
}

// 4) AISEO_Internal_Linking: should not hard-block on get_api_key() outside its is_ai_ready() helper
$il_file = $plugin_dir . '/includes/class-aiseo-internal-linking.php';
$il_lines = file($il_file);
$il_rm = new ReflectionMethod('AISEO_Internal_Linking', 'is_ai_ready');
$il_helper_start = $il_rm->getStartLine();
$il_helper_end   = $il_rm->getEndLine();
foreach ($il_lines as $idx => $line) {
	$ln = $idx + 1;
	if ($ln >= $il_helper_start && $ln <= $il_helper_end) {
		continue;
	}
	if (preg_match('/get_api_key\s*\(/', $line)) {
		$wp_ai_audit_failures[] = 'AISEO_Internal_Linking hard get_api_key() at ' . $rel_path($il_file) . ':' . $ln;
	}
}

$record(
	'4. WP 7.0 AI (P0-05)',
	'Zero hard OpenAI-key blocks in structured/alt/vision/internal-linking when WP AI is ready',
	empty($wp_ai_audit_failures),
	empty($wp_ai_audit_failures) ? 'All 4 codepaths check WP AI / is_ai_ready() first' : implode(' | ', $wp_ai_audit_failures)
);

// =========================================================================
// 5. SETTINGS AI OPTION ALIGNMENT (P0-14)
// =========================================================================

$settings_file = $plugin_dir . '/admin/views/settings.php';
$api_file      = $plugin_dir . '/includes/class-aiseo-api.php';
$settings_src  = file_get_contents($settings_file);
$api_src       = file_get_contents($api_file);

$option_keys = array(
	'aiseo_api_max_tokens',
	'aiseo_api_temperature',
	'aiseo_rate_limit_per_minute',
);
$opt_failures = array();
foreach ($option_keys as $opt) {
	$writes = preg_match("/update_option\(\s*['\"]" . preg_quote($opt, '/') . "['\"]/", $settings_src);
	$reads  = preg_match("/get_option\(\s*['\"]" . preg_quote($opt, '/') . "['\"]/", $settings_src);
	$api_uses = preg_match("/get_option\(\s*['\"]" . preg_quote($opt, '/') . "['\"]/", $api_src);
	if (!$writes) {
		$opt_failures[] = "settings.php does not update_option('$opt')";
	}
	if (!$reads) {
		$opt_failures[] = "settings.php does not get_option('$opt')";
	}
	if (!$api_uses) {
		$opt_failures[] = "class-aiseo-api.php does not get_option('$opt')";
	}
}

$record(
	'5. Settings (P0-14)',
	'settings.php reads & writes aiseo_api_max_tokens, aiseo_api_temperature, aiseo_rate_limit_per_minute matching AISEO_API',
	empty($opt_failures),
	empty($opt_failures) ? 'All 3 option keys read & written in settings.php and consumed in AISEO_API' : implode(' | ', $opt_failures)
);

// =========================================================================
// 6. STATIC HYGIENE GREPS
// =========================================================================

$grep_files = function ($files, $regex, $skip_comments = true) use ($rel_path) {
	$hits = array();
	foreach ($files as $f) {
		$lines = file($f);
		if (!is_array($lines)) {
			continue;
		}
		foreach ($lines as $idx => $line) {
			$trimmed = trim($line);
			if ($skip_comments && (strpos($trimmed, '//') === 0 || strpos($trimmed, '*') === 0 || strpos($trimmed, '/*') === 0)) {
				continue;
			}
			if (preg_match($regex, $line)) {
				$hits[] = $rel_path($f) . ':' . ($idx + 1) . ' => ' . trim($line);
			}
		}
	}
	return $hits;
};

// 6a. wp_remote_get( in competitor/backlink
$ssrf_files = array(
	$plugin_dir . '/includes/class-aiseo-competitor.php',
	$plugin_dir . '/includes/class-aiseo-backlink.php',
);
$hits_remote_get = $grep_files($ssrf_files, '/\bwp_remote_get\s*\(/');
$record(
	'6. Static Hygiene',
	'Zero wp_remote_get( in class-aiseo-competitor.php & class-aiseo-backlink.php',
	empty($hits_remote_get),
	empty($hits_remote_get) ? '0 matches (uses wp_safe_remote_get)' : implode(' | ', $hits_remote_get)
);

// 6b. .html( / innerHTML / alert( / confirm( / prompt( in admin/js & js
$hits_js_dom = $grep_files($js_files, '/(\.html\s*\(|\binnerHTML\b|\b(?:window\.)?(?:alert|confirm|prompt)\s*\()/');
$record(
	'6. Static Hygiene',
	'Zero .html( / innerHTML / alert( / confirm( / prompt( in admin/js & js',
	empty($hits_js_dom),
	empty($hits_js_dom) ? '0 matches across ' . count($js_files) . ' JS files' : implode(' | ', $hits_js_dom)
);

// 6c. onclick= in admin/views
$view_files = $list_files($plugin_dir . '/admin/views', 'php');
$hits_onclick = $grep_files($view_files, '/\bonclick\s*=/i');
$record(
	'6. Static Hygiene',
	'Zero inline onclick= in admin/views',
	empty($hits_onclick),
	empty($hits_onclick) ? '0 matches across ' . count($view_files) . ' view files' : implode(' | ', $hits_onclick)
);

// 6d. #826eb4 in admin/css
$css_files = $list_files($plugin_dir . '/admin/css', 'css');
$hits_legacy_purple = $grep_files($css_files, '/#826eb4/i', false);
$record(
	'6. Static Hygiene',
	'Zero legacy #826eb4 color in admin/css',
	empty($hits_legacy_purple),
	empty($hits_legacy_purple) ? '0 matches across ' . count($css_files) . ' CSS files' : implode(' | ', $hits_legacy_purple)
);

// 6e. isPrimary / isSecondary / isLink in admin/js
$admin_js_files = $list_files($plugin_dir . '/admin/js', 'js');
$hits_deprecated_props = $grep_files($admin_js_files, '/\b(isPrimary|isSecondary|isLink)\b/');
$record(
	'6. Static Hygiene',
	'Zero deprecated Gutenberg Button props (isPrimary/isSecondary/isLink) in admin/js',
	empty($hits_deprecated_props),
	empty($hits_deprecated_props) ? '0 matches across ' . count($admin_js_files) . ' admin JS files' : implode(' | ', $hits_deprecated_props)
);

// =========================================================================
// 7. BATCHES F1–F4 REGRESSION, SECURITY & UPGRADE EDGE-CASE TESTS (25–40)
// =========================================================================

// --- Test 25: Upgrade Safety (aiseo_redirects_count === false self-heals) ---
$orig_redirects_count = get_option('aiseo_redirects_count', '__AISEO_MISSING__');
try {
	global $wpdb;
	$redirects_mgr = new AISEO_Redirects();
	$redirects_mgr->ensure_tables();
	delete_option('aiseo_redirects_count');
	$before_val = get_option('aiseo_redirects_count', false);
	$redirects_mgr->process_redirect('/aiseo-qa-upgrade-self-heal-' . wp_generate_password(8, false));
	$healed_val = get_option('aiseo_redirects_count', false);
	$actual_row_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_redirects");
	$healed_ok = ($before_val === false) && ($healed_val !== false) && is_numeric($healed_val) && ((int) $healed_val === $actual_row_count);
	$record(
		'7. Regression (F1–F4)',
		'Test 25: Upgrade safety — aiseo_redirects_count self-heals from false in process_redirect()',
		$healed_ok,
		'before=' . var_export($before_val, true) . ', healed=' . var_export($healed_val, true) . ', actual_rows=' . $actual_row_count
	);
} finally {
	if ($orig_redirects_count === '__AISEO_MISSING__') {
		delete_option('aiseo_redirects_count');
	} else {
		update_option('aiseo_redirects_count', $orig_redirects_count, true);
	}
}

// --- Test 26: Homepage Takeover Guard (redirect_changed_slug) ---
$f_temp_posts_26 = array();
$orig_user_f = get_current_user_id();
$admins_f = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
$admin_f_id = !empty($admins_f) ? (int) $admins_f[0] : 0;
try {
	global $wpdb;
	wp_set_current_user($admin_f_id);
	$redirects_mgr_26 = new AISEO_Redirects();
	$redirects_mgr_26->ensure_tables();

	$root_before = (int) $wpdb->get_var(
		$wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s", '/')
	);

	$draft_pid = wp_insert_post(array(
		'post_title'   => 'AISEO QA Homepage Guard Test',
		'post_content' => 'Draft content for slug guard test.',
		'post_status'  => 'draft',
		'post_name'    => 'aiseo-qa-draft-old-slug',
		'post_author'  => $admin_f_id,
	), true);

	if (is_wp_error($draft_pid)) {
		$record('7. Regression (F1–F4)', 'Test 26: Homepage takeover guard in redirect_changed_slug()', false, 'Failed to create temp post: ' . $draft_pid->get_error_message());
	} else {
		$f_temp_posts_26[] = (int) $draft_pid;
		$post_before = clone get_post($draft_pid);
		$post_before->post_status = 'draft';
		$post_before->post_name = 'aiseo-qa-draft-old-slug';

		$post_after = clone $post_before;
		$post_after->post_status = 'publish';
		$post_after->post_name = 'aiseo-qa-published-new-slug-' . strtolower(wp_generate_password(6, false));

		$redirects_mgr_26->redirect_changed_slug($draft_pid, $post_after, $post_before);

		// Also simulate empty-slug draft -> publish transition where get_permalink() could resolve to root.
		$post_before_empty = clone $post_before;
		$post_before_empty->post_name = '';
		$redirects_mgr_26->redirect_changed_slug($draft_pid, $post_after, $post_before_empty);

		$root_after = (int) $wpdb->get_var(
			$wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s", '/')
		);
		$slug_row = $wpdb->get_var(
			$wpdb->prepare("SELECT id FROM {$wpdb->prefix}aiseo_redirects WHERE source_url LIKE %s", '%' . $wpdb->esc_like('aiseo-qa-draft-old-slug') . '%')
		);

		$guard_ok = ($root_after === $root_before) && empty($slug_row);
		$record(
			'7. Regression (F1–F4)',
			'Test 26: Homepage takeover guard — draft->publish slug edit creates NO / redirect',
			$guard_ok,
			'root_before=' . $root_before . ', root_after=' . $root_after . ', draft_slug_redirect=' . var_export($slug_row, true)
		);
	}
} finally {
	foreach ($f_temp_posts_26 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

// --- Test 27: ONLY_FULL_GROUP_BY + count(null) in get_404_errors() & get_redirects() ---
$redirects_mgr_27 = new AISEO_Redirects();
$redirects_mgr_27->ensure_tables();
global $wpdb;
$sql_errors_27 = array();

$wpdb->last_error = '';
$r_404_def = $redirects_mgr_27->get_404_errors();
if ($wpdb->last_error !== '') {
	$sql_errors_27[] = 'get_404_errors(default): ' . $wpdb->last_error;
}
$wpdb->last_error = '';
$r_404_ts = $redirects_mgr_27->get_404_errors(array('orderby' => 'timestamp'));
if ($wpdb->last_error !== '') {
	$sql_errors_27[] = 'get_404_errors(timestamp): ' . $wpdb->last_error;
}
$wpdb->last_error = '';
$r_red_def = $redirects_mgr_27->get_redirects();
if ($wpdb->last_error !== '') {
	$sql_errors_27[] = 'get_redirects(default): ' . $wpdb->last_error;
}
$wpdb->last_error = '';
$r_red_ts = $redirects_mgr_27->get_redirects(array('orderby' => 'timestamp'));
if ($wpdb->last_error !== '') {
	$sql_errors_27[] = 'get_redirects(timestamp): ' . $wpdb->last_error;
}

$shape_ok_27 = is_array($r_404_def) && isset($r_404_def['errors'], $r_404_def['total']) && is_array($r_404_def['errors']) && is_int($r_404_def['total'])
	&& is_array($r_404_ts) && isset($r_404_ts['errors'], $r_404_ts['total']) && is_array($r_404_ts['errors']) && is_int($r_404_ts['total'])
	&& is_array($r_red_def) && isset($r_red_def['redirects'], $r_red_def['total']) && is_array($r_red_def['redirects']) && is_int($r_red_def['total'])
	&& is_array($r_red_ts) && isset($r_red_ts['redirects'], $r_red_ts['total']) && is_array($r_red_ts['redirects']) && is_int($r_red_ts['total']);

$record(
	'7. Regression (F1–F4)',
	'Test 27: ONLY_FULL_GROUP_BY + count(null) — get_404_errors() & get_redirects() return clean arrays with 0 SQL errors',
	empty($sql_errors_27) && $shape_ok_27,
	empty($sql_errors_27) && $shape_ok_27
		? '404s=' . $r_404_ts['total'] . ', redirects=' . $r_red_ts['total'] . ', 0 SQL errors'
		: 'SQL errors: ' . implode(' | ', $sql_errors_27) . '; shape_ok=' . var_export($shape_ok_27, true)
);

// --- Test 28: Unscored Post Fallback (_aiseo_seo_score) ---
$f_temp_posts_28 = array();
try {
	wp_set_current_user($admin_f_id);
	$unique_28_title = 'AISEO QA Unscored Fallback ' . wp_generate_password(8, false);
	$unscored_pid = wp_insert_post(array(
		'post_title'   => $unique_28_title,
		'post_content' => 'Unscored post fallback test content.',
		'post_status'  => 'draft',
		'post_author'  => $admin_f_id,
	), true);

	if (is_wp_error($unscored_pid)) {
		$record('7. Regression (F1–F4)', 'Test 28: Unscored post returns seo_score === null (not 0)', false, 'Failed to create temp post: ' . $unscored_pid->get_error_message());
	} else {
		$f_temp_posts_28[] = (int) $unscored_pid;
		// Remove _aiseo_seo_score written by save_post hook to simulate an unscored legacy post.
		delete_post_meta($unscored_pid, '_aiseo_seo_score');

		$meta_exists = metadata_exists('post', $unscored_pid, '_aiseo_seo_score');
		$raw_meta = get_post_meta($unscored_pid, '_aiseo_seo_score', true);

		$bulk_edit = new AISEO_Bulk_Edit();
		$edit_list = $bulk_edit->get_posts_for_editing(array(
			's'           => $unique_28_title,
			'post_status' => 'draft',
			'per_page'    => 20,
		));

		$found_item = null;
		if (is_array($edit_list) && !empty($edit_list['items'])) {
			foreach ($edit_list['items'] as $item) {
				if ((int) $item['ID'] === (int) $unscored_pid) {
					$found_item = $item;
					break;
				}
			}
		}

		$unscored_ok = ($meta_exists === false)
			&& ($raw_meta === '')
			&& is_array($found_item)
			&& array_key_exists('seo_score', $found_item)
			&& ($found_item['seo_score'] === null);

		$record(
			'7. Regression (F1–F4)',
			'Test 28: Unscored post fallback — metadata_exists=false, raw="", bulk edit seo_score===null',
			$unscored_ok,
			'meta_exists=' . var_export($meta_exists, true)
				. ', raw=' . var_export($raw_meta, true)
				. ', bulk_seo_score=' . var_export($found_item ? $found_item['seo_score'] : 'ITEM_NOT_FOUND', true)
		);
	}
} finally {
	foreach ($f_temp_posts_28 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

// --- Test 29: Gutenberg Score Hook Registration on Boot ---
$rest_after_insert_post_hook = has_action('rest_after_insert_post', array('AISEO_Analysis', 'handle_rest_after_insert'));
$hooks_ok_29 = ($boot_save_post_score_hook !== false)
	&& ($boot_rest_score_init_hook !== false)
	&& ($rest_after_insert_post_hook !== false);
$record(
	'7. Regression (F1–F4)',
	'Test 29: Gutenberg score hooks registered immediately on boot (save_post & rest_api_init/rest_after_insert_post)',
	$hooks_ok_29,
	'boot save_post priority=' . var_export($boot_save_post_score_hook, true)
		. ', boot rest_api_init priority=' . var_export($boot_rest_score_init_hook, true)
		. ', rest_after_insert_post priority=' . var_export($rest_after_insert_post_hook, true)
);

// --- Test 30: Gutenberg meta-box-loader=1 FAQ & Primary Category Preservation (P0-06) ---
$f_temp_posts_30 = array();
$orig_post_30 = $_POST;
$orig_req_30  = $_REQUEST;
try {
	wp_set_current_user($admin_f_id);
	$default_cat_id = (int) get_option('default_category', 1);
	if ($default_cat_id <= 0) {
		$default_cat_id = 1;
	}
	$mb_pid = wp_insert_post(array(
		'post_title'    => 'AISEO QA Metabox Loader Preservation Test',
		'post_content'  => 'Content for meta-box-loader preservation test.',
		'post_status'   => 'draft',
		'post_author'   => $admin_f_id,
		'post_category' => array($default_cat_id),
	), true);

	if (is_wp_error($mb_pid)) {
		$record('7. Regression (F1–F4)', 'Test 30: Gutenberg meta-box-loader=1 preserves _aiseo_faqs & _aiseo_primary_category', false, 'Failed to create temp post: ' . $mb_pid->get_error_message());
	} else {
		$f_temp_posts_30[] = (int) $mb_pid;
		$expected_faqs = array(
			array('question' => 'Does Gutenberg preserve FAQs?', 'answer' => 'Yes, meta-box-loader skips overwriting them.'),
		);
		update_post_meta($mb_pid, '_aiseo_faqs', $expected_faqs);
		update_post_meta($mb_pid, '_aiseo_primary_category', $default_cat_id);

		$_REQUEST['meta-box-loader']    = '1';
		$_POST['aiseo_metabox_nonce']   = wp_create_nonce('aiseo_metabox_nonce');
		$_POST['aiseo_faq_question']    = array('');
		$_POST['aiseo_faq_answer']      = array('');
		$_POST['aiseo_primary_category'] = '';

		$mb_obj = new AISEO_Metabox();
		$mb_obj->save_metabox($mb_pid, get_post($mb_pid));

		$after_faqs = get_post_meta($mb_pid, '_aiseo_faqs', true);
		$after_pcat = (int) get_post_meta($mb_pid, '_aiseo_primary_category', true);

		$preserved_ok = ($after_faqs === $expected_faqs) && ($after_pcat === $default_cat_id);
		$record(
			'7. Regression (F1–F4)',
			'Test 30: Gutenberg meta-box-loader=1 preserves _aiseo_faqs & _aiseo_primary_category (P0-06)',
			$preserved_ok,
			'faqs_preserved=' . var_export($after_faqs === $expected_faqs, true)
				. ', primary_cat_before=' . $default_cat_id . ', after=' . $after_pcat
		);
	}
} finally {
	$_POST    = $orig_post_30;
	$_REQUEST = $orig_req_30;
	foreach ($f_temp_posts_30 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

// --- Test 31: Unauthenticated Non-Public CPT Block (GET /aiseo/v1/head/{id}) ---
$f_temp_posts_31 = array();
try {
	wp_set_current_user($admin_f_id);
	$wp_block_pid = wp_insert_post(array(
		'post_title'   => 'AISEO QA Non-Public wp_block Test',
		'post_content' => '<!-- wp:paragraph --><p>Private reusable block</p><!-- /wp:paragraph -->',
		'post_status'  => 'publish',
		'post_type'    => 'wp_block',
		'post_author'  => $admin_f_id,
	), true);

	if (is_wp_error($wp_block_pid)) {
		$record('7. Regression (F1–F4)', 'Test 31: GET /aiseo/v1/head/{id} blocks unauthenticated wp_block CPT', false, 'Failed to create wp_block: ' . $wp_block_pid->get_error_message());
	} else {
		$f_temp_posts_31[] = (int) $wp_block_pid;
		wp_set_current_user(0);
		$head_req = new WP_REST_Request('GET', '/aiseo/v1/head/' . $wp_block_pid);
		$head_res = rest_do_request($head_req);
		$head_status = (int) $head_res->get_status();
		$blocked_ok = in_array($head_status, array(403, 404), true);
		$record(
			'7. Regression (F1–F4)',
			'Test 31: GET /aiseo/v1/head/{id} blocks unauthenticated non-public wp_block CPT (404/403)',
			$blocked_ok,
			'wp_block ID=' . $wp_block_pid . ', status=' . $head_status
		);
	}
} finally {
	foreach ($f_temp_posts_31 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

// --- Test 32: Read-Only GET /aiseo/v1/faq/get/{post_id} ---
$f_temp_posts_32 = array();
$http_calls_32 = array();
$block_http_32 = function ($preempt, $parsed_args, $url) use (&$http_calls_32) {
	$http_calls_32[] = $url;
	return new WP_Error('aiseo_qa_http_blocked', 'External HTTP blocked during read-only FAQ test');
};
try {
	wp_set_current_user($admin_f_id);
	$faq_pid = wp_insert_post(array(
		'post_title'   => 'AISEO QA Read-Only FAQ Endpoint Test',
		'post_content' => 'Content for read-only FAQ REST test.',
		'post_status'  => 'draft',
		'post_author'  => $admin_f_id,
	), true);

	if (is_wp_error($faq_pid)) {
		$record('7. Regression (F1–F4)', 'Test 32: GET /aiseo/v1/faq/get/{post_id} returns saved FAQs with 0 HTTP calls', false, 'Failed to create temp post: ' . $faq_pid->get_error_message());
	} else {
		$f_temp_posts_32[] = (int) $faq_pid;
		$saved_faqs_32 = array(
			array('question' => 'How fast is FAQ retrieval?', 'answer' => 'Instant from postmeta with zero AI calls.'),
		);
		update_post_meta($faq_pid, '_aiseo_faqs', $saved_faqs_32);

		add_filter('pre_http_request', $block_http_32, 10, 3);
		$faq_req = new WP_REST_Request('GET', '/aiseo/v1/faq/get/' . $faq_pid);
		$faq_res = rest_do_request($faq_req);
		$faq_status = (int) $faq_res->get_status();
		$faq_data = $faq_res->get_data();

		$faq_ok = ($faq_status === 200)
			&& is_array($faq_data)
			&& !empty($faq_data['success'])
			&& isset($faq_data['data']['faqs'])
			&& ($faq_data['data']['faqs'] === $saved_faqs_32)
			&& empty($http_calls_32);

		$record(
			'7. Regression (F1–F4)',
			'Test 32: Read-only GET /aiseo/v1/faq/get/{post_id} returns saved FAQs with zero external HTTP/AI calls',
			$faq_ok,
			'status=' . $faq_status . ', faq_count=' . (isset($faq_data['data']['faqs']) && is_array($faq_data['data']['faqs']) ? count($faq_data['data']['faqs']) : 0) . ', http_calls=' . count($http_calls_32)
		);
	}
} finally {
	remove_filter('pre_http_request', $block_http_32, 10);
	foreach ($f_temp_posts_32 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

// --- Test 33: CSV Formula Injection Neutralization ---
$csv_cases = array(
	'=CMD()'     => '"\'=CMD()"',
	'+1+1'       => '"\'+1+1"',
	'-2+3'       => '"\'-2+3"',
	'@SUM(A1)'   => '"\'@SUM(A1)"',
	'quote"test' => '"quote""test"',
);
$csv_failures = array();
foreach ($csv_cases as $input => $expected) {
	$actual = AISEO_Helpers::escape_csv_cell($input);
	if ($actual !== $expected) {
		$csv_failures[] = "input={$input} expected={$expected} got={$actual}";
	}
}
$record(
	'7. Regression (F1–F4)',
	'Test 33: CSV formula injection neutralization in AISEO_Helpers::escape_csv_cell()',
	empty($csv_failures),
	empty($csv_failures) ? 'All 5 cases (=, +, -, @, quote) neutralized & escaped accurately' : implode(' | ', $csv_failures)
);

// --- Test 34: REST Bulk Batch Limits (>20 items returns HTTP 400 aiseo_batch_too_large) ---
try {
	wp_set_current_user($admin_f_id);

	$req_bc = new WP_REST_Request('POST', '/aiseo/v1/post/bulk-create');
	$req_bc->set_param('posts', array_fill(0, 21, array('topic' => 'QA Batch Limit Test')));
	$res_bc = rest_do_request($req_bc);
	$bc_status = (int) $res_bc->get_status();
	$bc_data   = $res_bc->get_data();
	$bc_code   = is_array($bc_data) && isset($bc_data['code']) ? $bc_data['code'] : '';

	$req_bg = new WP_REST_Request('POST', '/aiseo/v1/bulk/generate');
	$req_bg->set_param('post_ids', range(1, 21));
	$res_bg = rest_do_request($req_bg);
	$bg_status = (int) $res_bg->get_status();
	$bg_data   = $res_bg->get_data();
	$bg_code   = is_array($bg_data) && isset($bg_data['code']) ? $bg_data['code'] : '';

	$batch_ok = ($bc_status === 400 && $bc_code === 'aiseo_batch_too_large')
		&& ($bg_status === 400 && $bg_code === 'aiseo_batch_too_large');

	$record(
		'7. Regression (F1–F4)',
		'Test 34: REST bulk batch limits — 21 items rejected with 400 aiseo_batch_too_large',
		$batch_ok,
		'bulk-create=' . $bc_status . '/' . $bc_code . ', bulk/generate=' . $bg_status . '/' . $bg_code
	);
} finally {
	wp_set_current_user($orig_user_f);
}

// --- Test 35: AISEO_Rank_Tracker Lazy Table Safety ---
global $wpdb;
$rt_live = new AISEO_Rank_Tracker();
$wpdb->last_error = '';
$rt_kw_live = $rt_live->get_all_keywords();
$rt_err_1 = $wpdb->last_error;
$wpdb->last_error = '';
$rt_sum_live = $rt_live->get_summary();
$rt_err_2 = $wpdb->last_error;

// Also explicitly exercise the missing-table guard path even if the table happens to exist locally.
$rt_missing = new AISEO_Rank_Tracker();
$ref_rt_exists = new ReflectionProperty('AISEO_Rank_Tracker', 'table_exists_cache');
if (PHP_VERSION_ID < 80100) {
	$ref_rt_exists->setAccessible(true);
}
$ref_rt_exists->setValue($rt_missing, false);
$wpdb->last_error = '';
$rt_kw_missing = $rt_missing->get_all_keywords();
$rt_sum_missing = $rt_missing->get_summary();
$rt_err_3 = $wpdb->last_error;

$rt_ok = ($rt_err_1 === '' && $rt_err_2 === '' && $rt_err_3 === '')
	&& is_array($rt_kw_live)
	&& is_array($rt_sum_live) && isset($rt_sum_live['total_keywords'])
	&& ($rt_kw_missing === array())
	&& is_array($rt_sum_missing) && ($rt_sum_missing['total_keywords'] === 0);

$record(
	'7. Regression (F1–F4)',
	'Test 35: AISEO_Rank_Tracker::get_all_keywords() & get_summary() safe with 0 SQL errors when table is absent',
	$rt_ok,
	$rt_ok
		? 'live_keywords=' . count($rt_kw_live) . ', missing_table_guard=ok, 0 SQL errors'
		: 'errors=[' . $rt_err_1 . '; ' . $rt_err_2 . '; ' . $rt_err_3 . ']'
);

// --- Test 36: AISEO_Taxonomy_SEO::update_term_meta() Key Allowlist ---
$orig_tax_meta_36 = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, '__AISEO_MISSING__');
$temp_term_36 = 0;
try {
	$inserted_term = wp_insert_term('AISEO QA Tax Allowlist ' . wp_generate_password(6, false), 'category');
	$temp_term_36 = (!is_wp_error($inserted_term) && isset($inserted_term['term_id'])) ? (int) $inserted_term['term_id'] : 999999991;

	$tax_seo_36 = new AISEO_Taxonomy_SEO();
	$tax_seo_36->update_term_meta($temp_term_36, 'category', array(
		'title'             => 'Safe',
		'injected_evil_key' => 'boom',
	));

	$raw_tax_opt = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, array());
	$stored_term_entry = (is_array($raw_tax_opt) && isset($raw_tax_opt['category'][$temp_term_36]))
		? $raw_tax_opt['category'][$temp_term_36]
		: array();

	$tax_allow_ok = is_array($stored_term_entry)
		&& isset($stored_term_entry['title']) && ($stored_term_entry['title'] === 'Safe')
		&& !array_key_exists('injected_evil_key', $stored_term_entry);

	$record(
		'7. Regression (F1–F4)',
		'Test 36: AISEO_Taxonomy_SEO::update_term_meta() enforces key allowlist (drops injected_evil_key)',
		$tax_allow_ok,
		'stored_keys=' . implode(',', array_keys($stored_term_entry))
	);
} finally {
	if ($orig_tax_meta_36 === '__AISEO_MISSING__') {
		delete_option(AISEO_Taxonomy_SEO::OPTION_KEY);
	} else {
		update_option(AISEO_Taxonomy_SEO::OPTION_KEY, $orig_tax_meta_36);
	}
	if ($temp_term_36 > 0 && $temp_term_36 !== 999999991) {
		wp_delete_term($temp_term_36, 'category');
	}
}

// --- Test 37: convert_html_to_blocks() & set_img_alt_attribute() ---
$ref_admin_cls = new ReflectionClass('AISEO_Admin');
$admin_stub = $ref_admin_cls->newInstanceWithoutConstructor();
$ref_blocks_m = new ReflectionMethod('AISEO_Admin', 'convert_html_to_blocks');
$ref_imgalt_m = new ReflectionMethod('AISEO_Admin', 'set_img_alt_attribute');
if (PHP_VERSION_ID < 80100) {
	$ref_blocks_m->setAccessible(true);
	$ref_imgalt_m->setAccessible(true);
}

$blocks_out = $ref_blocks_m->invoke($admin_stub, '<h2>Heading</h2><p>Body</p><ul><li>Item</li></ul>');
$blocks_ok = is_string($blocks_out)
	&& strpos($blocks_out, '<!-- wp:heading') !== false
	&& strpos($blocks_out, '<!-- wp:list') !== false
	&& strpos($blocks_out, '<p><h2>') === false;

$alt_out = $ref_imgalt_m->invoke($admin_stub, '<img src="a.jpg" alt="">', 'Price $100 and $1');
$alt_expected = '<img src="a.jpg" alt="Price $100 and $1">';
$alt_ok = ($alt_out === $alt_expected) && (substr_count(strtolower($alt_out), 'alt=') === 1);

$record(
	'7. Regression (F1–F4)',
	'Test 37: AISEO_Admin::convert_html_to_blocks() & set_img_alt_attribute() ($100/$1 safe, valid blocks)',
	$blocks_ok && $alt_ok,
	'blocks_ok=' . var_export($blocks_ok, true) . ', alt_out=' . $alt_out
);

// --- Test 38: Legacy Praison Import Dispatch (AISEO_Import_Export::import_from('praison')) ---
try {
	wp_set_current_user($admin_f_id);
	$ie_38 = new AISEO_Import_Export();
	$praison_res = $ie_38->import_from('praison', array('overwrite' => false));
	$praison_ok = !is_wp_error($praison_res)
		&& is_array($praison_res)
		&& array_key_exists('imported', $praison_res)
		&& array_key_exists('success', $praison_res)
		&& array_key_exists('count', $praison_res);
	$record(
		'7. Regression (F1–F4)',
		'Test 38: AISEO_Import_Export::import_from("praison") dispatches legacy importer (not Unknown source)',
		$praison_ok,
		is_wp_error($praison_res)
			? 'WP_Error: ' . $praison_res->get_error_message()
			: 'keys=' . implode(',', array_keys($praison_res)) . ', imported=' . (int) $praison_res['imported']
	);
} finally {
	wp_set_current_user($orig_user_f);
}

// --- Test 39: Block Metadata (blocks/faq & blocks/breadcrumbs) & Registered apiVersion 3 ---
$block_specs_39 = array(
	'aiseo/faq'         => $plugin_dir . '/blocks/faq/block.json',
	'aiseo/breadcrumbs' => $plugin_dir . '/blocks/breadcrumbs/block.json',
);
$block_failures_39 = array();
$registry_39 = WP_Block_Type_Registry::get_instance();
foreach ($block_specs_39 as $block_name => $json_path) {
	if (!file_exists($json_path)) {
		$block_failures_39[] = $rel_path($json_path) . ' missing';
		continue;
	}
	$decoded = json_decode((string) file_get_contents($json_path), true);
	if (!is_array($decoded) || !isset($decoded['apiVersion']) || (int) $decoded['apiVersion'] !== 3) {
		$block_failures_39[] = $rel_path($json_path) . ' invalid JSON or apiVersion !== 3';
		continue;
	}
	$reg_block = $registry_39->get_registered($block_name);
	$attributes = $decoded['attributes'] ?? array();
	if (!$reg_block || !is_callable($reg_block->render_callback) || array_intersect_key($reg_block->attributes, $attributes) !== $attributes) {
		$block_failures_39[] = $block_name . ' missing its render callback or registered attributes';
	} elseif (version_compare(get_bloginfo('version'), '5.6', '>=') && (int) $reg_block->api_version !== 3) {
		$block_failures_39[] = $block_name . ' missing api_version 3';
	}
}
$record(
	'7. Regression (F1–F4)',
	'Test 39: FAQ and breadcrumbs register their render callbacks and attributes',
	empty($block_failures_39),
	empty($block_failures_39) ? 'Both block.json files specify apiVersion 3 and both blocks are registered' : implode(' | ', $block_failures_39)
);

// --- Test 40: Protocol-Relative URL Rejection & Check #10 Keyword Uniqueness ---
$hits_proto_rel = $grep_files($js_files, '#/\^\(https\?:\\\\/\\\\/\|\\\\/\)/i#');
$f_temp_posts_40 = array();
$dup_ok_40 = false;
$dup_detail_40 = '';
try {
	wp_set_current_user($admin_f_id);
	$dup_kw_40 = 'aiseo qa unique kw ' . strtolower(wp_generate_password(8, false));

	$kw_pid_1 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Keyword Uniqueness Post 1',
		'post_content' => 'First published post for Check #10 keyword uniqueness.',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);
	$kw_pid_2 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Keyword Uniqueness Post 2',
		'post_content' => 'Second published post for Check #10 keyword uniqueness.',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);

	if (!is_wp_error($kw_pid_1)) {
		$f_temp_posts_40[] = (int) $kw_pid_1;
		update_post_meta($kw_pid_1, '_aiseo_focus_keyword', $dup_kw_40);
	}
	if (!is_wp_error($kw_pid_2)) {
		$f_temp_posts_40[] = (int) $kw_pid_2;
		update_post_meta($kw_pid_2, '_aiseo_focus_keyword', $dup_kw_40);
	}

	if (!is_wp_error($kw_pid_1) && !is_wp_error($kw_pid_2)) {
		$dup_res = AISEO_Analysis::count_duplicate_focus_keyword($kw_pid_1, strtoupper($dup_kw_40));
		$dup_ok_40 = is_array($dup_res)
			&& isset($dup_res['count'], $dup_res['first_post_id'])
			&& ((int) $dup_res['count'] === 1)
			&& ((int) $dup_res['first_post_id'] === (int) $kw_pid_2);
		$dup_detail_40 = 'dup_count=' . (isset($dup_res['count']) ? (int) $dup_res['count'] : -1)
			. ', first_post_id=' . (isset($dup_res['first_post_id']) ? (int) $dup_res['first_post_id'] : 0)
			. ' (expected ' . (int) $kw_pid_2 . ')';
	} else {
		$dup_detail_40 = 'Failed to insert temp published posts';
	}
} finally {
	foreach ($f_temp_posts_40 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

$record(
	'7. Regression (F1–F4)',
	'Test 40: Zero old protocol-relative URL regex in JS & Check #10 count_duplicate_focus_keyword() detects duplicates',
	empty($hits_proto_rel) && $dup_ok_40,
	(empty($hits_proto_rel) ? '0 legacy URL regex matches across ' . count($js_files) . ' JS files' : 'Legacy regex: ' . implode(' | ', $hits_proto_rel))
		. '; ' . $dup_detail_40
);

// =========================================================================
// 8. DUAL-SURFACE AGENT READINESS & HARDENED LLMS / ROBOTS SUITE (41–52)
// =========================================================================

$get_header_list = function ($response, $header_name) {
	$val = wp_remote_retrieve_header($response, $header_name);
	if (is_array($val)) {
		return array_values(array_map('strval', $val));
	}
	if (is_string($val) && $val !== '') {
		return array($val);
	}
	return array();
};

$get_header_joined = function ($response, $header_name) use ($get_header_list) {
	return implode(', ', $get_header_list($response, $header_name));
};

$restore_option = function ($option_key, $orig_val) {
	if ($orig_val === '__AISEO_MISSING__') {
		delete_option($option_key);
	} else {
		update_option($option_key, $orig_val);
	}
};

// --- Test 41: Hardened /llms.txt Live HTTP & Security ---
$orig_blog_public_41  = get_option('blog_public', '__AISEO_MISSING__');
$orig_enable_llms_41  = get_option('aiseo_enable_llms', '__AISEO_MISSING__');
$orig_llms_full_41    = get_option('aiseo_enable_llms_full', '__AISEO_MISSING__');
$orig_agent_41        = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
$temp_posts_41        = array();
try {
	wp_set_current_user($admin_f_id);
	update_option('blog_public', '1');
	update_option('aiseo_enable_llms', '1');
	AISEO_Llms::clear_cache();

	$llms_http = wp_remote_get(home_url('/llms.txt'), array(
		'sslverify' => false,
		'timeout'   => 10,
	));
	$llms_err = is_wp_error($llms_http) ? $llms_http->get_error_message() : '';
	$llms_code = $llms_err === '' ? (int) wp_remote_retrieve_response_code($llms_http) : 0;
	$llms_ct   = $llms_err === '' ? (string) $get_header_joined($llms_http, 'content-type') : '';
	$llms_rob  = $llms_err === '' ? (string) $get_header_joined($llms_http, 'x-robots-tag') : '';
	$llms_tok  = $llms_err === '' ? (int) wp_remote_retrieve_header($llms_http, 'x-markdown-tokens') : 0;
	$llms_body = $llms_err === '' ? (string) wp_remote_retrieve_body($llms_http) : '';
	$llms_http_ok = ($llms_err === '')
		&& ($llms_code === 200)
		&& (stripos($llms_ct, 'text/markdown') !== false)
		&& (stripos($llms_rob, 'noindex') !== false)
		&& ($llms_tok > 0)
		&& (bool) preg_match('/^#\s+\S/m', $llms_body);

	// Shortcode & HTML entity check in document_full()
	$llms_marker_41 = 'AISEOQA41' . wp_generate_password(6, false);
	$llms_pid_41 = wp_insert_post(array(
		'post_title'   => 'AISEO QA LLMS ' . $llms_marker_41 . ' &amp; Entities',
		'post_content' => '<p>Intro ' . $llms_marker_41 . ' Tom &amp; Jerry [gallery ids="1,2,3"] end.</p>',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);
	$shortcode_ok_41 = false;
	if (!is_wp_error($llms_pid_41)) {
		$temp_posts_41[] = (int) $llms_pid_41;
		AISEO_Llms::clear_cache();
		$llms_obj_41 = new AISEO_Llms();
		$full_doc_41 = $llms_obj_41->document_full();
		$shortcode_ok_41 = (strpos($full_doc_41, $llms_marker_41) !== false)
			&& (strpos($full_doc_41, '[gallery') === false)
			&& (strpos($full_doc_41, 'Tom &amp; Jerry') === false)
			&& (strpos($full_doc_41, 'Tom & Jerry') !== false);
	}

	// blog_public = '0' guard check
	update_option('blog_public', '0');
	AISEO_Llms::clear_cache();
	$site_public_false_41 = (AISEO_Agent_Discovery::is_site_public() === false);
	$private_doc_41 = (new AISEO_Llms())->document();
	$private_doc_hides_post = (strpos($private_doc_41, $llms_marker_41) === false);
	$private_http_41 = wp_remote_get(home_url('/llms.txt'), array(
		'sslverify' => false,
		'timeout'   => 10,
	));
	$private_code_41 = is_wp_error($private_http_41) ? 0 : (int) wp_remote_retrieve_response_code($private_http_41);
	$private_guard_ok_41 = $site_public_false_41 && $private_doc_hides_post && ($private_code_41 !== 200);

	$record(
		'8. Agent Readiness',
		'Test 41: Hardened /llms.txt live HTTP (200, noindex, x-markdown-tokens), shortcode/entity hygiene, blog_public=0 guard',
		$llms_http_ok && $shortcode_ok_41 && $private_guard_ok_41,
		'http=' . $llms_code . ', tokens=' . $llms_tok . ', robots="' . $llms_rob
			. '", shortcode_entity_ok=' . var_export($shortcode_ok_41, true)
			. ', blog_public_0_code=' . $private_code_41 . ', is_site_public=false:' . var_export($site_public_false_41, true)
			. ($llms_err !== '' ? ', err=' . $llms_err : '')
	);
} finally {
	foreach ($temp_posts_41 as $pid) {
		wp_delete_post($pid, true);
	}
	$restore_option('blog_public', $orig_blog_public_41);
	$restore_option('aiseo_enable_llms', $orig_enable_llms_41);
	$restore_option('aiseo_enable_llms_full', $orig_llms_full_41);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_41);
	AISEO_Llms::clear_cache();
	wp_set_current_user($orig_user_f);
}

// --- Test 42: RFC 8288 HTTP Link Discovery Headers Live HTTP Probe ---
$orig_blog_public_42 = get_option('blog_public', '__AISEO_MISSING__');
$orig_enable_llms_42 = get_option('aiseo_enable_llms', '__AISEO_MISSING__');
$orig_agent_42       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
try {
	update_option('blog_public', '1');
	update_option('aiseo_enable_llms', '1');
	$settings_42 = AISEO_Agent_Discovery::get_settings();
	$settings_42['link_headers'] = '1';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_42);

	$home_res_42 = wp_remote_get(home_url('/'), array(
		'sslverify' => false,
		'timeout'   => 10,
		'headers'   => array('Accept' => 'text/html'),
	));
	$err_42 = is_wp_error($home_res_42) ? $home_res_42->get_error_message() : '';
	$code_42 = $err_42 === '' ? (int) wp_remote_retrieve_response_code($home_res_42) : 0;
	$link_list_42 = $err_42 === '' ? $get_header_list($home_res_42, 'link') : array();
	$link_joined_42 = implode(', ', $link_list_42);

	$has_llms_link_42 = strpos($link_joined_42, '</llms.txt>; rel="describedby"; type="text/markdown"') !== false;
	$no_sitemap_rel_42 = stripos($link_joined_42, 'rel="sitemap"') === false;
	$len_ok_42 = strlen($link_joined_42) <= AISEO_Agent_Discovery::MAX_LINK_HEADER_BYTES;

	$record(
		'8. Agent Readiness',
		'Test 42: RFC 8288 HTTP Link discovery headers on / (describedby llms.txt, no rel=sitemap, <=1024 bytes)',
		($err_42 === '') && ($code_42 === 200) && $has_llms_link_42 && $no_sitemap_rel_42 && $len_ok_42,
		'http=' . $code_42 . ', link_bytes=' . strlen($link_joined_42)
			. ', has_llms=' . var_export($has_llms_link_42, true)
			. ', no_sitemap=' . var_export($no_sitemap_rel_42, true)
			. ($err_42 !== '' ? ', err=' . $err_42 : '')
	);
} finally {
	$restore_option('blog_public', $orig_blog_public_42);
	$restore_option('aiseo_enable_llms', $orig_enable_llms_42);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_42);
}

// --- Test 43: Per-Post Markdown Twin (/*.md) Live HTTP Round-Trip + SEO Headers ---
$orig_blog_public_43 = get_option('blog_public', '__AISEO_MISSING__');
$orig_agent_43       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
$temp_posts_43       = array();
$temp_users_43       = array();
$fake_sc_executed_43 = false;
try {
	wp_set_current_user($admin_f_id);
	update_option('blog_public', '1');
	$settings_43 = AISEO_Agent_Discovery::get_settings();
	$settings_43['link_headers']   = '1';
	$settings_43['markdown_twins'] = '1';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_43);

	$suffix_43 = strtolower(wp_generate_password(6, false));
	$secret_login_43 = 'aiseo_qa_secret_login_' . $suffix_43;
	$secret_email_43 = 'aiseo_qa_secret_' . $suffix_43 . '@example.test';
	$author_id_43 = wp_insert_user(array(
		'user_login'   => $secret_login_43,
		'user_pass'    => wp_generate_password(16, true),
		'user_email'   => $secret_email_43,
		'display_name' => 'AISEO QA Display Author',
		'role'         => 'author',
	));
	if (!is_wp_error($author_id_43)) {
		$temp_users_43[] = (int) $author_id_43;
	} else {
		$author_id_43 = $admin_f_id;
	}

	$raw_content_43 = '<h2>Agent Heading</h2>'
		. '<p><strong>Bold Text</strong> [gallery ids="1,2"] <script>alert(1)</script> '
		. '<a href="javascript:alert(1)">bad</a> <a href="https://example.com">ok</a></p>'
		. '<ul><li>First item</li><li>Second item</li></ul>';

	// Bypass KSES momentarily so <script> and javascript: actually land in post_content to test converter sanitization.
	kses_remove_filters();
	$md_pid_43 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Markdown Twin ' . $suffix_43,
		'post_name'    => 'aiseo-qa-md-twin-' . $suffix_43,
		'post_content' => $raw_content_43,
		'post_status'  => 'publish',
		'post_author'  => (int) $author_id_43,
	), true);
	kses_init_filters();

	if (is_wp_error($md_pid_43)) {
		$record('8. Agent Readiness', 'Test 43: Per-post Markdown twin (/*.md) live HTTP round-trip & SEO headers', false, 'Failed to create temp post: ' . $md_pid_43->get_error_message());
	} else {
		$temp_posts_43[] = (int) $md_pid_43;
		$permalink_43 = (string) get_permalink($md_pid_43);
		$canonical_43 = AISEO_Meta::canonical_url_raw($md_pid_43);
		$md_url_43    = untrailingslashit($permalink_43) . '.md';

		$md_res_43 = wp_remote_get($md_url_43, array(
			'sslverify' => false,
			'timeout'   => 10,
		));
		$md_err_43  = is_wp_error($md_res_43) ? $md_res_43->get_error_message() : '';
		$md_code_43 = $md_err_43 === '' ? (int) wp_remote_retrieve_response_code($md_res_43) : 0;
		$md_ct_43   = $md_err_43 === '' ? (string) $get_header_joined($md_res_43, 'content-type') : '';
		$md_rob_43  = $md_err_43 === '' ? (string) $get_header_joined($md_res_43, 'x-robots-tag') : '';
		$md_tok_43  = $md_err_43 === '' ? (int) wp_remote_retrieve_header($md_res_43, 'x-markdown-tokens') : 0;
		$md_link_43 = $md_err_43 === '' ? (string) $get_header_joined($md_res_43, 'link') : '';
		$md_body_43 = $md_err_43 === '' ? (string) wp_remote_retrieve_body($md_res_43) : '';

		// Also verify registered [fake_shortcode] is stripped without executing via AISEO_Markdown::render_post().
		add_shortcode('fake_shortcode', function () use (&$fake_sc_executed_43) {
			$fake_sc_executed_43 = true;
			return 'FAKE_SC_EXECUTED';
		});
		$post_copy_43 = clone get_post($md_pid_43);
		$post_copy_43->post_content .= '<p>[fake_shortcode]</p>';
		$inproc_md_43 = (new AISEO_Markdown())->render_post($post_copy_43);
		remove_shortcode('fake_shortcode');
		$fake_sc_ok_43 = ($fake_sc_executed_43 === false)
			&& (strpos($inproc_md_43, '[fake_shortcode]') === false)
			&& (strpos($inproc_md_43, 'FAKE_SC_EXECUTED') === false);

		// Verify HTML permalink advertises <post.md>; rel="alternate"; type="text/markdown" in Link header.
		$html_res_43 = wp_remote_get($permalink_43, array(
			'sslverify' => false,
			'timeout'   => 10,
			'headers'   => array('Accept' => 'text/html'),
		));
		$html_code_43 = is_wp_error($html_res_43) ? 0 : (int) wp_remote_retrieve_response_code($html_res_43);
		$html_link_43 = is_wp_error($html_res_43) ? '' : (string) $get_header_joined($html_res_43, 'link');
		$html_alt_ok_43 = ($html_code_43 === 200)
			&& (strpos($html_link_43, '<' . $md_url_43 . '>; rel="alternate"; type="text/markdown"') !== false);

		$body_checks_43 = array(
			'yaml_start'     => substr($md_body_43, 0, 3) === '---',
			'heading_h2'     => strpos($md_body_43, '## Agent Heading') !== false,
			'bold'           => strpos($md_body_43, '**Bold Text**') !== false,
			'list'           => strpos($md_body_43, '- First item') !== false,
			'valid_link'     => strpos($md_body_43, '[ok](https://example.com)') !== false,
			'no_script'      => stripos($md_body_43, '<script') === false,
			'no_js_scheme'   => stripos($md_body_43, 'javascript:') === false,
			'no_gallery_sc'  => strpos($md_body_43, '[gallery') === false,
			'no_user_login'  => strpos($md_body_43, $secret_login_43) === false,
			'no_user_email'  => strpos($md_body_43, $secret_email_43) === false,
			'fake_sc_ok'     => $fake_sc_ok_43,
		);
		$failed_body_43 = array_keys(array_filter($body_checks_43, function ($v) {
			return !$v;
		}));

		$headers_ok_43 = ($md_err_43 === '')
			&& ($md_code_43 === 200)
			&& (stripos($md_ct_43, 'text/markdown') !== false)
			&& (stripos($md_rob_43, 'noindex') !== false)
			&& ($md_tok_43 > 0)
			&& (strpos($md_link_43, 'rel="canonical"') !== false)
			&& (strpos($md_link_43, '<' . $canonical_43 . '>') !== false);

		$record(
			'8. Agent Readiness',
			'Test 43: Per-post Markdown twin (/*.md) live HTTP round-trip, XSS/PII/shortcode safety, & HTML Link alternate',
			$headers_ok_43 && empty($failed_body_43) && $html_alt_ok_43,
			'md_http=' . $md_code_43 . ', tokens=' . $md_tok_43 . ', html_alt_link=' . var_export($html_alt_ok_43, true)
				. (empty($failed_body_43) ? ', all 11 body/security checks passed' : ', failed_body=' . implode(',', $failed_body_43))
				. ($md_err_43 !== '' ? ', err=' . $md_err_43 : '')
		);
	}
} finally {
	remove_shortcode('fake_shortcode');
	kses_init_filters();
	foreach ($temp_posts_43 as $pid) {
		wp_delete_post($pid, true);
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ($temp_users_43 as $uid) {
		wp_delete_user($uid);
	}
	$restore_option('blog_public', $orig_blog_public_43);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_43);
	wp_set_current_user($orig_user_f);
}

// --- Test 44: Index Markdown (/index.md) Live HTTP Probe ---
$orig_blog_public_44 = get_option('blog_public', '__AISEO_MISSING__');
$orig_agent_44       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
try {
	update_option('blog_public', '1');
	$settings_44 = AISEO_Agent_Discovery::get_settings();
	$settings_44['markdown_twins'] = '1';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_44);

	$idx_res_44 = wp_remote_get(home_url('/index.md'), array(
		'sslverify' => false,
		'timeout'   => 10,
	));
	$idx_err_44  = is_wp_error($idx_res_44) ? $idx_res_44->get_error_message() : '';
	$idx_code_44 = $idx_err_44 === '' ? (int) wp_remote_retrieve_response_code($idx_res_44) : 0;
	$idx_ct_44   = $idx_err_44 === '' ? (string) $get_header_joined($idx_res_44, 'content-type') : '';
	$idx_rob_44  = $idx_err_44 === '' ? (string) $get_header_joined($idx_res_44, 'x-robots-tag') : '';
	$idx_tok_44  = $idx_err_44 === '' ? (int) wp_remote_retrieve_header($idx_res_44, 'x-markdown-tokens') : 0;
	$idx_body_44 = $idx_err_44 === '' ? (string) wp_remote_retrieve_body($idx_res_44) : '';

	$idx_ok_44 = ($idx_err_44 === '')
		&& ($idx_code_44 === 200)
		&& (stripos($idx_ct_44, 'text/markdown') !== false)
		&& (stripos($idx_rob_44, 'noindex') !== false)
		&& ($idx_tok_44 > 0)
		&& (substr($idx_body_44, 0, 3) === '---');

	$record(
		'8. Agent Readiness',
		'Test 44: Index Markdown (/index.md) live HTTP probe (200, text/markdown, noindex, x-markdown-tokens)',
		$idx_ok_44,
		'http=' . $idx_code_44 . ', ct="' . $idx_ct_44 . '", robots="' . $idx_rob_44 . '", tokens=' . $idx_tok_44
			. ($idx_err_44 !== '' ? ', err=' . $idx_err_44 : '')
	);
} finally {
	$restore_option('blog_public', $orig_blog_public_44);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_44);
}

// --- Test 45: Strict Exposure Gatekeeper + Live 404 on Noindex/Password ---
$orig_blog_public_45 = get_option('blog_public', '__AISEO_MISSING__');
$orig_agent_45       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
$temp_posts_45       = array();
$block_filter_45     = null;
try {
	wp_set_current_user($admin_f_id);
	update_option('blog_public', '1');
	$settings_45 = AISEO_Agent_Discovery::get_settings();
	$settings_45['markdown_twins'] = '1';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_45);

	$suf_45 = strtolower(wp_generate_password(6, false));

	// (a) draft post
	$draft_45 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Gate Draft ' . $suf_45,
		'post_content' => 'Draft body',
		'post_status'  => 'draft',
		'post_author'  => $admin_f_id,
	), true);
	if (!is_wp_error($draft_45)) {
		$temp_posts_45[] = (int) $draft_45;
	}

	// (b) password-protected published post
	$pw_45 = wp_insert_post(array(
		'post_title'    => 'AISEO QA Gate Password ' . $suf_45,
		'post_name'     => 'aiseo-qa-gate-pw-' . $suf_45,
		'post_content'  => 'Secret password body',
		'post_status'   => 'publish',
		'post_password' => 'topsecret45',
		'post_author'   => $admin_f_id,
	), true);
	if (!is_wp_error($pw_45)) {
		$temp_posts_45[] = (int) $pw_45;
	}

	// (c) published post with _aiseo_noindex = '1'
	$noindex_45 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Gate Noindex ' . $suf_45,
		'post_name'    => 'aiseo-qa-gate-noindex-' . $suf_45,
		'post_content' => 'Noindex body',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);
	if (!is_wp_error($noindex_45)) {
		$temp_posts_45[] = (int) $noindex_45;
		update_post_meta($noindex_45, '_aiseo_noindex', '1');
	}

	// (d) published post with _aiseo_exclude_sitemap = '1'
	$exmap_45 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Gate Exclude Sitemap ' . $suf_45,
		'post_content' => 'Excluded from sitemap body',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);
	if (!is_wp_error($exmap_45)) {
		$temp_posts_45[] = (int) $exmap_45;
		update_post_meta($exmap_45, '_aiseo_exclude_sitemap', '1');
	}

	// (e) wp_block non-viewable CPT
	$block_45 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Gate wp_block ' . $suf_45,
		'post_content' => '<!-- wp:paragraph --><p>Reusable block</p><!-- /wp:paragraph -->',
		'post_status'  => 'publish',
		'post_type'    => 'wp_block',
		'post_author'  => $admin_f_id,
	), true);
	if (!is_wp_error($block_45)) {
		$temp_posts_45[] = (int) $block_45;
	}

	// (f) normal published post blocked via aiseo_markdown_can_expose_post filter
	$filt_45 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Gate Filter ' . $suf_45,
		'post_content' => 'Paywalled via filter',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);
	if (!is_wp_error($filt_45)) {
		$temp_posts_45[] = (int) $filt_45;
	}

	$gate_failures_45 = array();
	if (is_wp_error($draft_45) || AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($draft_45)) !== false) {
		$gate_failures_45[] = 'draft_not_blocked';
	}
	if (is_wp_error($pw_45) || AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($pw_45)) !== false) {
		$gate_failures_45[] = 'password_not_blocked';
	}
	if (is_wp_error($noindex_45) || AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($noindex_45)) !== false) {
		$gate_failures_45[] = 'noindex_not_blocked';
	}
	if (is_wp_error($exmap_45) || AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($exmap_45)) !== false) {
		$gate_failures_45[] = 'exclude_sitemap_not_blocked';
	}
	if (is_wp_error($block_45) || AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($block_45)) !== false) {
		$gate_failures_45[] = 'wp_block_not_blocked';
	}
	if (!is_wp_error($filt_45)) {
		$before_filter_45 = AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($filt_45));
		$block_filter_45 = function ($can_expose, $post) use ($filt_45) {
			if ($post instanceof WP_Post && (int) $post->ID === (int) $filt_45) {
				return false;
			}
			return $can_expose;
		};
		add_filter('aiseo_markdown_can_expose_post', $block_filter_45, 10, 2);
		$after_filter_45 = AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($filt_45));
		if ($before_filter_45 !== true || $after_filter_45 !== false) {
			$gate_failures_45[] = 'filter_override_failed(before=' . var_export($before_filter_45, true) . ',after=' . var_export($after_filter_45, true) . ')';
		}
	} else {
		$gate_failures_45[] = 'filter_post_insert_failed';
	}

	// Live HTTP GET .md on noindex published post -> 404
	$noindex_http_code_45 = 0;
	if (!is_wp_error($noindex_45)) {
		$noindex_md_url_45 = untrailingslashit((string) get_permalink($noindex_45)) . '.md';
		$noindex_res_45 = wp_remote_get($noindex_md_url_45, array(
			'sslverify' => false,
			'timeout'   => 10,
		));
		$noindex_http_code_45 = is_wp_error($noindex_res_45) ? 0 : (int) wp_remote_retrieve_response_code($noindex_res_45);
		if ($noindex_http_code_45 !== 404) {
			$gate_failures_45[] = 'live_noindex_md_status=' . $noindex_http_code_45 . '(expected 404)';
		}
	}

	// Live HTTP GET .md on password-protected published post -> 404
	$pw_http_code_45 = 0;
	if (!is_wp_error($pw_45)) {
		$pw_md_url_45 = untrailingslashit((string) get_permalink($pw_45)) . '.md';
		$pw_res_45 = wp_remote_get($pw_md_url_45, array(
			'sslverify' => false,
			'timeout'   => 10,
		));
		$pw_http_code_45 = is_wp_error($pw_res_45) ? 0 : (int) wp_remote_retrieve_response_code($pw_res_45);
		if ($pw_http_code_45 !== 404) {
			$gate_failures_45[] = 'live_password_md_status=' . $pw_http_code_45 . '(expected 404)';
		}
	}

	$record(
		'8. Agent Readiness',
		'Test 45: Strict exposure gatekeeper blocks draft/password/noindex/exclude_sitemap/wp_block/filter & live 404 on .md',
		empty($gate_failures_45),
		empty($gate_failures_45)
			? 'All 6 gatekeeper checks blocked; live noindex .md=404, live password .md=404'
			: implode(' | ', $gate_failures_45)
	);

	$settings_45['accept_markdown'] = '1';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_45);
	$snippet_title = 'AISEO QA snippet preference ' . $suf_45;
	$snippet_post = wp_insert_post(array(
		'post_title' => $snippet_title,
		'post_content' => 'Public text for the snippet preference regression test.',
		'post_status' => 'publish',
		'post_author' => $admin_f_id,
	), true);
	if (!is_wp_error($snippet_post)) {
		$temp_posts_45[] = $snippet_post;
		$llms = new AISEO_Llms();
		$initially_listed = strpos($llms->document(), $snippet_title) !== false
			&& strpos($llms->document_full(), $snippet_title) !== false;
		update_post_meta($snippet_post, '_aiseo_nosnippet', '1');
		$llms_purged = get_transient(AISEO_Llms::cache_key(false)) === false
			&& get_transient(AISEO_Llms::cache_key(true)) === false;
		$url = get_permalink($snippet_post);
		$twin = wp_remote_get(untrailingslashit($url) . '.md');
		$query_twin = wp_remote_get(add_query_arg('aiseo_format', 'markdown', $url));
		$html = wp_remote_get($url, array('headers' => array('Accept' => 'text/markdown')));
		update_option('blog_public', '0');
		$private_html = wp_remote_get($url);
		update_option('blog_public', '1');
		preg_match('/<meta name=["\']robots["\'] content=["\']([^"\']+)["\']/i', wp_remote_retrieve_body($html), $public_robots);
		preg_match('/<meta name=["\']robots["\'] content=["\']([^"\']+)["\']/i', wp_remote_retrieve_body($private_html), $private_robots);
		$record(
			'8. Agent Readiness',
			'Nosnippet immediately excludes a post from generated discovery output and retains the HTML page',
			$initially_listed && $llms_purged
				&& strpos($llms->document(), $snippet_title) === false
				&& strpos($llms->document_full(), $snippet_title) === false
				&& strpos((new AISEO_Markdown())->render_index(), $snippet_title) === false
				&& wp_remote_retrieve_response_code($twin) === 404
				&& wp_remote_retrieve_response_code($query_twin) === 404
				&& wp_remote_retrieve_response_code($html) === 200
				&& strpos(wp_remote_retrieve_header($html, 'content-type'), 'text/html') !== false
				&& strpos($public_robots[1] ?? '', 'nosnippet') !== false
				&& strpos($private_robots[1] ?? '', 'noindex') !== false
		);
	} else {
		$record('8. Agent Readiness', 'Create a nosnippet post fixture', false, $snippet_post->get_error_message());
	}
} finally {
	if ($block_filter_45 !== null) {
		remove_filter('aiseo_markdown_can_expose_post', $block_filter_45, 10);
	}
	foreach ($temp_posts_45 as $pid) {
		wp_delete_post($pid, true);
	}
	$restore_option('blog_public', $orig_blog_public_45);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_45);
	wp_set_current_user($orig_user_f);
}

// --- Test 46: Same-URL Accept: text/markdown Negotiation + Cache-Bypass Headers ---
$orig_blog_public_46 = get_option('blog_public', '__AISEO_MISSING__');
$orig_agent_46       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
$temp_posts_46       = array();
try {
	wp_set_current_user($admin_f_id);
	update_option('blog_public', '1');
	$settings_46 = AISEO_Agent_Discovery::get_settings();
	$settings_46['accept_markdown'] = '1';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_46);

	$suf_46 = strtolower(wp_generate_password(6, false));
	$neg_pid_46 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Content Negotiation ' . $suf_46,
		'post_name'    => 'aiseo-qa-negotiation-' . $suf_46,
		'post_content' => '<p>Negotiation test paragraph.</p>',
		'post_status'  => 'publish',
		'post_author'  => $admin_f_id,
	), true);

	if (is_wp_error($neg_pid_46)) {
		$record('8. Agent Readiness', 'Test 46: Same-URL Accept: text/markdown negotiation & cache-bypass headers', false, 'Failed to create temp post: ' . $neg_pid_46->get_error_message());
	} else {
		$temp_posts_46[] = (int) $neg_pid_46;
		$neg_url_46 = (string) get_permalink($neg_pid_46);

		// 1) Accept: text/markdown -> Markdown + strict cache-bypass headers
		$r_md_46 = wp_remote_get($neg_url_46, array(
			'sslverify' => false,
			'timeout'   => 10,
			'headers'   => array('Accept' => 'text/markdown'),
		));
		$md_code_46 = is_wp_error($r_md_46) ? 0 : (int) wp_remote_retrieve_response_code($r_md_46);
		$md_ct_46   = is_wp_error($r_md_46) ? '' : (string) $get_header_joined($r_md_46, 'content-type');
		$md_vary_46 = is_wp_error($r_md_46) ? '' : (string) $get_header_joined($r_md_46, 'vary');
		$md_cc_46   = is_wp_error($r_md_46) ? '' : (string) $get_header_joined($r_md_46, 'cache-control');
		$md_rob_46  = is_wp_error($r_md_46) ? '' : (string) $get_header_joined($r_md_46, 'x-robots-tag');
		$md_tok_46  = is_wp_error($r_md_46) ? 0 : (int) wp_remote_retrieve_header($r_md_46, 'x-markdown-tokens');

		// 2) Accept: */* -> HTML (never Markdown)
		$r_any_46 = wp_remote_get($neg_url_46, array(
			'sslverify' => false,
			'timeout'   => 10,
			'headers'   => array('Accept' => '*/*'),
		));
		$any_ct_46 = is_wp_error($r_any_46) ? '' : (string) $get_header_joined($r_any_46, 'content-type');

		// 3) Accept: text/html, */*;q=0.8 -> HTML
		$r_html_46 = wp_remote_get($neg_url_46, array(
			'sslverify' => false,
			'timeout'   => 10,
			'headers'   => array('Accept' => 'text/html, */*;q=0.8'),
		));
		$html_ct_46 = is_wp_error($r_html_46) ? '' : (string) $get_header_joined($r_html_46, 'content-type');

		// 4) User-Agent: GPTBot/1.0 + Accept: text/html -> HTML (zero UA cloaking)
		$r_bot_46 = wp_remote_get($neg_url_46, array(
			'sslverify'  => false,
			'timeout'    => 10,
			'user-agent' => 'GPTBot/1.0',
			'headers'    => array('Accept' => 'text/html'),
		));
		$bot_ct_46 = is_wp_error($r_bot_46) ? '' : (string) $get_header_joined($r_bot_46, 'content-type');

		// Verify negotiated Markdown uses the shared helper that disables page caching.
		$m_neg_46 = $extract_method_body('AISEO_Agent_Discovery', 'serve_negotiated_markdown');
		$m_cache_46 = $extract_method_body('AISEO_Agent_Discovery', 'prevent_page_cache');
		$has_donotcache_46 = strpos($m_neg_46['body'], 'self::prevent_page_cache();') !== false
			&& strpos($m_cache_46['body'], "define('DONOTCACHEPAGE', true)") !== false;

		$neg_ok_46 = ($md_code_46 === 200)
			&& (stripos($md_ct_46, 'text/markdown') !== false)
			&& (stripos($md_vary_46, 'accept') !== false)
			&& (stripos($md_cc_46, 'private') !== false)
			&& (stripos($md_cc_46, 'no-store') !== false)
			&& (stripos($md_rob_46, 'noindex') !== false)
			&& ($md_tok_46 > 0)
			&& $has_donotcache_46
			&& (stripos($any_ct_46, 'text/html') !== false)
			&& (stripos($html_ct_46, 'text/html') !== false)
			&& (stripos($bot_ct_46, 'text/html') !== false);

		$record(
			'8. Agent Readiness',
			'Test 46: Same-URL Accept: text/markdown negotiation, cache-bypass headers (DONOTCACHEPAGE/Vary/no-store), & zero UA cloaking',
			$neg_ok_46,
			'md_code=' . $md_code_46 . ', ct="' . $md_ct_46 . '", vary="' . $md_vary_46
				. '", cc="' . $md_cc_46 . '", tokens=' . $md_tok_46
				. ', wildcard_ct="' . $any_ct_46 . '", gptbot_html_ct="' . $bot_ct_46 . '"'
		);
	}
} finally {
	foreach ($temp_posts_46 as $pid) {
		wp_delete_post($pid, true);
	}
	$restore_option('blog_public', $orig_blog_public_46);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_46);
	wp_set_current_user($orig_user_f);
}

// --- Test 47: MCP Server Card (/.well-known/mcp/server-card.json & /.well-known/mcp.json) ---
$orig_blog_public_47 = get_option('blog_public', '__AISEO_MISSING__');
$orig_agent_47       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
try {
	update_option('blog_public', '1');
	$valid_mcp_ep_47 = 'https://example.com/mcp';
	$settings_47 = AISEO_Agent_Discovery::get_settings();
	$settings_47['mcp_server_card']  = '1';
	$settings_47['mcp_endpoint_url'] = $valid_mcp_ep_47;
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_47);

	$mcp_failures_47 = array();
	foreach (array('/.well-known/mcp/server-card.json', '/.well-known/mcp.json') as $card_path_47) {
		$res_47 = wp_remote_get(home_url($card_path_47), array(
			'sslverify' => false,
			'timeout'   => 10,
		));
		if (is_wp_error($res_47)) {
			$mcp_failures_47[] = $card_path_47 . ' error: ' . $res_47->get_error_message();
			continue;
		}
		$c_code = (int) wp_remote_retrieve_response_code($res_47);
		$c_ct   = (string) $get_header_joined($res_47, 'content-type');
		$c_rob  = (string) $get_header_joined($res_47, 'x-robots-tag');
		$c_body = (string) wp_remote_retrieve_body($res_47);
		$c_json = json_decode($c_body, true);
		if ($c_code !== 200 || stripos($c_ct, 'application/json') === false || stripos($c_rob, 'noindex') === false || !is_array($c_json) || strpos($c_body, $valid_mcp_ep_47) === false) {
			$mcp_failures_47[] = $card_path_47 . ' failed (code=' . $c_code . ', ct=' . $c_ct . ', rob=' . $c_rob . ')';
		}
	}

	// Verify sanitize_settings() rejects insecure/JS/SSRF MCP URLs
	$san_http_47 = AISEO_Agent_Discovery::sanitize_settings(array('mcp_endpoint_url' => 'http://insecure.example/mcp'));
	$san_js_47   = AISEO_Agent_Discovery::sanitize_settings(array('mcp_endpoint_url' => 'javascript:alert(1)'));
	$san_ssrf_47 = AISEO_Agent_Discovery::sanitize_settings(array('mcp_endpoint_url' => 'https://127.0.0.1/mcp'));
	$san_good_47 = AISEO_Agent_Discovery::sanitize_settings(array('mcp_endpoint_url' => $valid_mcp_ep_47));

	if ($san_http_47['mcp_endpoint_url'] !== '') {
		$mcp_failures_47[] = 'http:// accepted';
	}
	if ($san_js_47['mcp_endpoint_url'] !== '') {
		$mcp_failures_47[] = 'javascript: accepted';
	}
	if ($san_ssrf_47['mcp_endpoint_url'] !== '') {
		$mcp_failures_47[] = '127.0.0.1 accepted';
	}
	if ($san_good_47['mcp_endpoint_url'] !== $valid_mcp_ep_47) {
		$mcp_failures_47[] = 'valid HTTPS rejected';
	}

	$record(
		'8. Agent Readiness',
		'Test 47: MCP Server Card (/.well-known/mcp/server-card.json & /.well-known/mcp.json) live HTTP + URL sanitization',
		empty($mcp_failures_47),
		empty($mcp_failures_47)
			? 'Both endpoints 200 application/json noindex with ' . $valid_mcp_ep_47 . '; http/js/127.0.0.1 rejected'
			: implode(' | ', $mcp_failures_47)
	);
} finally {
	$restore_option('blog_public', $orig_blog_public_47);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_47);
}

// --- Test 48: Content-Signal in robots.txt + sanitize_extra_rules() + Uncheck-All AI Crawlers Fix ---
$orig_agent_48        = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
$orig_ai_agents_48    = get_option('aiseo_blocked_ai_agents', '__AISEO_MISSING__');
$orig_ai_set_48       = get_option('aiseo_blocked_ai_agents_set', '__AISEO_MISSING__');
try {
	$settings_48 = AISEO_Agent_Discovery::get_settings();
	$settings_48['content_signal']  = '1';
	$settings_48['signal_search']   = 'yes';
	$settings_48['signal_ai_input'] = 'yes';
	$settings_48['signal_ai_train'] = 'no';
	update_option(AISEO_Agent_Discovery::OPTION_KEY, $settings_48);

	$robots_pub_48  = (string) apply_filters('robots_txt', "User-agent: *\nDisallow:\n", true);
	$robots_priv_48 = (string) apply_filters('robots_txt', "User-agent: *\nDisallow:\n", false);
	$sig_pub_ok_48  = strpos($robots_pub_48, 'Content-Signal: search=yes, ai-input=yes, ai-train=no') !== false;
	$sig_priv_ok_48 = strpos($robots_priv_48, 'Content-Signal:') === false;

	$robots_mgr_48 = new AISEO_Robots();
	$extra_san_48 = $robots_mgr_48->sanitize_extra_rules("User-agent: *\nContent-Signal: ai-train=no\nEvil-Header: boom");
	$extra_ok_48 = (strpos($extra_san_48, 'Content-Signal: ai-train=no') !== false)
		&& (strpos($extra_san_48, 'Evil-Header:') === false);

	$robots_mgr_48->save_blocked_ai_crawlers(array());
	$blocked_after_48 = $robots_mgr_48->get_blocked_ai_crawlers();
	$uncheck_ok_48 = ($blocked_after_48 === array());

	$record(
		'8. Agent Readiness',
		'Test 48: Content-Signal in robots.txt (public/private), sanitize_extra_rules(), & uncheck-all AI crawlers fix',
		$sig_pub_ok_48 && $sig_priv_ok_48 && $extra_ok_48 && $uncheck_ok_48,
		'sig_pub=' . var_export($sig_pub_ok_48, true)
			. ', sig_priv_hidden=' . var_export($sig_priv_ok_48, true)
			. ', extra_rules_ok=' . var_export($extra_ok_48, true)
			. ', blocked_after_uncheck_all=' . count($blocked_after_48)
	);
} finally {
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_48);
	$restore_option('aiseo_blocked_ai_agents', $orig_ai_agents_48);
	$restore_option('aiseo_blocked_ai_agents_set', $orig_ai_set_48);
}

// --- Test 49: AISEO_Meta::canonical_url_raw() No &amp; Corruption ---
$temp_posts_49 = array();
try {
	wp_set_current_user($admin_f_id);
	$can_pid_49 = wp_insert_post(array(
		'post_title'   => 'AISEO QA Canonical Raw Test',
		'post_content' => 'Canonical query amp test.',
		'post_status'  => 'draft',
		'post_author'  => $admin_f_id,
	), true);
	if (is_wp_error($can_pid_49)) {
		$record('8. Agent Readiness', 'Test 49: AISEO_Meta::canonical_url_raw() preserves raw & without &amp; corruption', false, 'Failed to create temp post: ' . $can_pid_49->get_error_message());
	} else {
		$temp_posts_49[] = (int) $can_pid_49;
		$target_raw_49 = 'https://example.com/page/?a=1&b=2';
		$target_esc_49 = 'https://example.com/page/?a=1&#038;b=2';
		update_post_meta($can_pid_49, '_aiseo_canonical_url', $target_raw_49);

		$got_raw_49 = AISEO_Meta::canonical_url_raw($can_pid_49);
		$got_esc_49 = AISEO_Meta::canonical_url(get_post($can_pid_49));

		$can_ok_49 = ($got_raw_49 === $target_raw_49)
			&& (strpos($got_raw_49, '&amp;') === false)
			&& ($got_esc_49 === $target_esc_49);

		$record(
			'8. Agent Readiness',
			'Test 49: AISEO_Meta::canonical_url_raw() preserves raw & while canonical_url() HTML-escapes &#038;',
			$can_ok_49,
			'raw="' . $got_raw_49 . '", escaped="' . $got_esc_49 . '"'
		);
	}
} finally {
	foreach ($temp_posts_49 as $pid) {
		wp_delete_post($pid, true);
	}
	wp_set_current_user($orig_user_f);
}

// --- Test 50: AISEO_Abilities::get_site_seo() agent_readiness Payload ---
$abilities_50 = new AISEO_Abilities();
$site_seo_50  = $abilities_50->get_site_seo();
$expected_flags_50 = array(
	'llms_txt',
	'llms_full_txt',
	'link_headers',
	'markdown_twins',
	'accept_markdown',
	'public_api',
	'mcp_server_card',
	'content_signal',
);
$missing_or_nonbool_50 = array();
if (!is_array($site_seo_50) || !isset($site_seo_50['agent_readiness']) || !is_array($site_seo_50['agent_readiness'])) {
	$missing_or_nonbool_50[] = 'agent_readiness missing';
} else {
	foreach ($expected_flags_50 as $flag_50) {
		if (!array_key_exists($flag_50, $site_seo_50['agent_readiness']) || !is_bool($site_seo_50['agent_readiness'][$flag_50])) {
			$missing_or_nonbool_50[] = $flag_50 . '=' . (array_key_exists($flag_50, $site_seo_50['agent_readiness']) ? gettype($site_seo_50['agent_readiness'][$flag_50]) : 'missing');
		}
	}
}
$record(
	'8. Agent Readiness',
	'Test 50: AISEO_Abilities::get_site_seo() returns agent_readiness payload with all 8 boolean flags',
	empty($missing_or_nonbool_50),
	empty($missing_or_nonbool_50)
		? 'All 8 flags present as booleans: ' . wp_json_encode($site_seo_50['agent_readiness'])
		: implode(' | ', $missing_or_nonbool_50)
);

// --- Test 51: Zero SQL Regression on AISEO_Schema::aggregation_document() Caching & Viewable CPTs ---
$orig_schema_trans_51 = get_transient('aiseo_schema_aggregation_doc');
try {
	global $wpdb;
	delete_transient('aiseo_schema_aggregation_doc');
	$schema_51 = new AISEO_Schema();
	$wpdb->last_error = '';
	$doc_fresh_51 = $schema_51->aggregation_document(true);
	$err_fresh_51 = $wpdb->last_error;

	$cached_51 = get_transient('aiseo_schema_aggregation_doc');

	$q_before_51 = (int) $wpdb->num_queries;
	$wpdb->last_error = '';
	$doc_cached_51 = $schema_51->aggregation_document();
	$err_cached_51 = $wpdb->last_error;
	$q_delta_51 = (int) $wpdb->num_queries - $q_before_51;

	$m_agg_51 = $extract_method_body('AISEO_Schema', 'aggregation_document');
	$uses_viewable_51 = strpos($m_agg_51['body'], 'is_post_type_viewable') !== false;

	$agg_ok_51 = ($err_fresh_51 === '')
		&& ($err_cached_51 === '')
		&& is_array($doc_fresh_51)
		&& isset($doc_fresh_51['@context'], $doc_fresh_51['@graph'])
		&& is_array($doc_fresh_51['@graph'])
		&& is_array($cached_51)
		&& isset($cached_51['@graph'])
		&& ($doc_cached_51 === $doc_fresh_51)
		&& $uses_viewable_51;

	$record(
		'8. Agent Readiness',
		'Test 51: AISEO_Schema::aggregation_document() populates transient cache with @graph, viewable CPTs, & 0 SQL errors',
		$agg_ok_51,
		'graph_nodes=' . (isset($doc_fresh_51['@graph']) && is_array($doc_fresh_51['@graph']) ? count($doc_fresh_51['@graph']) : 0)
			. ', cached_queries_delta=' . $q_delta_51
			. ', uses_viewable=' . var_export($uses_viewable_51, true)
			. ($err_fresh_51 !== '' || $err_cached_51 !== '' ? ', sql_err=' . $err_fresh_51 . '/' . $err_cached_51 : '')
	);
} finally {
	if ($orig_schema_trans_51 === false) {
		delete_transient('aiseo_schema_aggregation_doc');
	} else {
		set_transient('aiseo_schema_aggregation_doc', $orig_schema_trans_51, HOUR_IN_SECONDS);
	}
}

// --- Test 52: CRLF Header Injection Safety in AISEO_Agent_Discovery::build_discovery_links() ---
$orig_blog_public_52 = get_option('blog_public', '__AISEO_MISSING__');
$orig_llms_52        = get_option('aiseo_enable_llms', '__AISEO_MISSING__');
$orig_schema_52      = get_option('aiseo_enable_schema', '__AISEO_MISSING__');
$orig_agg_52         = get_option('aiseo_enable_schema_aggregation', '__AISEO_MISSING__');
$orig_agent_52       = get_option(AISEO_Agent_Discovery::OPTION_KEY, '__AISEO_MISSING__');
try {
	update_option('blog_public', '1');
	update_option('aiseo_enable_llms', '1');
	update_option('aiseo_enable_schema', '1');
	update_option('aiseo_enable_schema_aggregation', '1');
	update_option(AISEO_Agent_Discovery::OPTION_KEY, array(
		'link_headers'     => '1',
		'markdown_twins'   => '1',
		'accept_markdown'  => '0',
		'mcp_server_card'  => '1',
		'mcp_endpoint_url' => 'https://example.com/mcp',
		'content_signal'   => '0',
		'signal_search'    => 'yes',
		'signal_ai_input'  => 'yes',
		'signal_ai_train'  => 'no',
	));

	$links_52 = AISEO_Agent_Discovery::build_discovery_links();
	$combined_52 = implode(', ', $links_52);
	$crlf_failures_52 = array();

	if (empty($links_52)) {
		$crlf_failures_52[] = 'build_discovery_links() returned empty';
	}
	foreach ($links_52 as $lnk_52) {
		if (strpos($lnk_52, "\r") !== false || strpos($lnk_52, "\n") !== false) {
			$crlf_failures_52[] = 'CR/LF found in link entry';
		}
		if (stripos($lnk_52, '<script') !== false) {
			$crlf_failures_52[] = '<script found in link entry';
		}
		if (stripos($lnk_52, 'rel="sitemap"') !== false) {
			$crlf_failures_52[] = 'rel="sitemap" emitted';
		}
	}
	if (strlen($combined_52) > AISEO_Agent_Discovery::MAX_LINK_HEADER_BYTES) {
		$crlf_failures_52[] = 'combined length ' . strlen($combined_52) . ' > 1024';
	}

	// Adversarial check on format_link_entry() directly via Reflection
	$ref_fmt_52 = new ReflectionMethod('AISEO_Agent_Discovery', 'format_link_entry');
	if (PHP_VERSION_ID < 80100) {
		$ref_fmt_52->setAccessible(true);
	}
	$adv_crlf_52 = $ref_fmt_52->invoke(null, "/llms.txt\r\nX-Injected: evil<script>alert(1)</script>", 'describedby', 'text/markdown');
	if (strpos($adv_crlf_52, "\r") !== false || strpos($adv_crlf_52, "\n") !== false || stripos($adv_crlf_52, '<script') !== false) {
		$crlf_failures_52[] = 'format_link_entry leaked CRLF/script: ' . $adv_crlf_52;
	}
	$adv_proto_52 = $ref_fmt_52->invoke(null, '//evil.example/llms.txt', 'describedby', 'text/markdown');
	if ($adv_proto_52 !== '') {
		$crlf_failures_52[] = 'protocol-relative URL accepted: ' . $adv_proto_52;
	}
	$adv_xhost_52 = $ref_fmt_52->invoke(null, 'https://evil.example/llms.txt', 'describedby', 'text/markdown');
	if ($adv_xhost_52 !== '') {
		$crlf_failures_52[] = 'cross-host URL accepted: ' . $adv_xhost_52;
	}
	$adv_smap_52 = $ref_fmt_52->invoke(null, '/sitemap_index.xml', 'sitemap', 'application/xml');
	if ($adv_smap_52 !== '') {
		$crlf_failures_52[] = 'rel=sitemap accepted: ' . $adv_smap_52;
	}

	$record(
		'8. Agent Readiness',
		'Test 52: CRLF header injection, <script, protocol-relative, cross-host, & 1024B cap in build_discovery_links()',
		empty($crlf_failures_52),
		empty($crlf_failures_52)
			? count($links_52) . ' links emitted (' . strlen($combined_52) . ' bytes <= 1024); all adversarial payloads neutralized'
			: implode(' | ', $crlf_failures_52)
	);
} finally {
	$restore_option('blog_public', $orig_blog_public_52);
	$restore_option('aiseo_enable_llms', $orig_llms_52);
	$restore_option('aiseo_enable_schema', $orig_schema_52);
	$restore_option('aiseo_enable_schema_aggregation', $orig_agg_52);
	$restore_option(AISEO_Agent_Discovery::OPTION_KEY, $orig_agent_52);
}

// =========================================================================
// REPORT OUTPUT
// =========================================================================

echo "\n=== PRAISON AI SEO — SECURITY, WP 7.x & CONTRACT QA REPORT ===\n";
echo "WordPress: " . get_bloginfo('version') . " | PHP: " . PHP_VERSION . " | Plugin Dir: " . $plugin_dir . "\n\n";

$pass_count = 0;
$fail_count = 0;
foreach ($results as $r) {
	$status = $r['passed'] ? 'PASS' : 'FAIL';
	if ($r['passed']) {
		$pass_count++;
	} else {
		$fail_count++;
	}
	echo sprintf("[%s] %-28s | %s\n", $status, $r['section'], $r['name']);
	if ($r['detail'] !== '') {
		echo "       -> " . $r['detail'] . "\n";
	}
}

echo "\nSUMMARY: {$pass_count} PASSED, {$fail_count} FAILED (Total: " . count($results) . ")\n";

if ($fail_count > 0) {
	exit(1);
}
