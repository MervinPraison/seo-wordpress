<?php
/**
 * AISEO Import/Export WP-CLI Commands
 *
 * @package AISEO
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

/**
 * Import/Export WP-CLI Commands
 */
class AISEO_Import_Export_CLI {

    /**
     * Import saved SEO metadata from another plugin.
     *
     * Use the global --user flag to select the WordPress user for permission checks.
     *
     * ## OPTIONS
     *
     * <source>
     * : Source slug: yoast, rankmath, aioseo, seopress, seo-framework, slim-seo, smartcrawl, or surerank.
     *
     * [--post-type=<type>]
     * : Public post type to import. Defaults to all public types.
     *
     * [--limit=<number>]
     * : Maximum number of source posts to process. Use -1 for all (the default).
     *
     * [--batch-size=<number>]
     * : Process one batch of 1 to 250 source posts. Omit a positive limit and other migration scopes.
     *
     * [--after-id=<id>]
     * : Resume after the next_after_id from the last batch. Requires --batch-size.
     *
     * [--overwrite]
     * : Replace existing values when the source supplies a supported field.
     *
     * [--dry-run]
     * : Report planned changes without writing.
     *
     * [--published-only]
     * : Restrict the post scope to publish status.
     *
     * [--only-fields=<keys>]
     * : Limit the import to comma-separated mapped post fields, e.g. primary_category,primary_topic.
     *
     * [--skip-posts]
     * : Import only the selected non-post scopes.
     *
     * [--include-terms]
     * : Include taxonomy metadata for Yoast, Rank Math, All in One SEO, SEOPress, or SureRank.
     *
     * [--include-templates]
     * : Include default templates for Yoast, Rank Math, All in One SEO, or SEOPress.
     *
     * [--include-authors]
     * : Include supported author archive metadata on a single site (Yoast or Rank Math).
     *
     * [--include-settings]
     * : Include supported site identity, homepage metadata, verification codes and indexing rules.
     *
     * [--format=<format>]
     * : Format the migration report as table or json.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     */
    public function metadata($args, $assoc_args) {
        $this->run_metadata($args, $assoc_args, (bool) ($assoc_args['dry-run'] ?? false));
    }

    /**
     * Detect stored SEO data and registered compatibility hooks before a migration.
     *
     * ## OPTIONS
     *
     * [--source=<source>]
     * : Show only this supported source slug. Omit for all sources.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp aiseo migrate preflight --user=admin
     *     wp aiseo migrate preflight --source=yoast --format=json --user=admin
     */
    public function preflight($args, $assoc_args) {
        $this->require_user();
        if (!current_user_can('manage_options') && !current_user_can('aiseo_manage_settings')) {
            WP_CLI::error('Choose a --user who can manage SEO settings.');
        }
        $source = sanitize_key($assoc_args['source'] ?? 'auto');
        if ($source !== 'auto' && $source !== 'praison' && !in_array($source, AISEO_Import_Export::metadata_sources(), true)) {
            WP_CLI::error('Unknown migration source. Run preflight without --source to list supported providers.');
        }
        $counts = (new AISEO_Import_Export())->get_source_counts();
        $rows = array();
        foreach ($counts as $slug => $count) {
            if ($source === 'auto' || $slug === $source) {
                $rows[] = array('source' => $slug, 'posts' => $count);
            }
        }
        $hooks = $this->find_legacy_hooks($source);
        if (($assoc_args['format'] ?? 'table') === 'json') {
            WP_CLI::line(wp_json_encode(array('sources' => $rows, 'compatibility_hooks' => $hooks)));
            return;
        }
        WP_CLI\Utils\format_items('table', $rows, array('source', 'posts'));
        if ($hooks) {
            WP_CLI::log('Registered legacy hooks with callbacks to review before switching:');
            WP_CLI\Utils\format_items('table', $hooks, array('hook', 'known_source', 'possible_external', 'unclassified'));
        } else {
            WP_CLI::log('This CLI process found no registered legacy callbacks outside the known source plugin directories.');
        }
    }

    /** Inspect registered callbacks without running them or loading additional code. */
    private function find_legacy_hooks($source) {
        global $wp_filter;

        $families = array(
            'yoast' => array('wpseo_', array('wordpress-seo', 'wordpress-seo-premium')),
            'rankmath' => array('rank_math/', array('seo-by-rank-math', 'seo-by-rank-math-pro')),
            'aioseo' => array('aioseo_', array('all-in-one-seo-pack', 'all-in-one-seo-pack-pro')),
        );
        $rows = array();
        foreach ($families as $family => list($prefix, $directories)) {
            if ($source !== 'auto' && $source !== $family) {
                continue;
            }
            $roots = array();
            foreach ($directories as $directory) {
                $path = realpath(WP_PLUGIN_DIR . '/' . $directory);
                if ($path !== false) {
                    $roots[] = trailingslashit(wp_normalize_path($path));
                }
            }

            foreach ($wp_filter as $name => $hook) {
                if (strpos($name, $prefix) !== 0 || !($hook instanceof WP_Hook)) {
                    continue;
                }
                $row = array('hook' => $name, 'known_source' => 0, 'possible_external' => 0, 'unclassified' => 0);
                foreach ($hook->callbacks as $callbacks) {
                    foreach ($callbacks as $callback) {
                        $file = $this->legacy_callback_file($callback['function']);
                        $row[$this->legacy_callback_origin($file, $roots)]++;
                    }
                }
                if ($row['possible_external'] || $row['unclassified']) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    }

    /** Find the defining file for a loaded callback. */
    private function legacy_callback_file($callback) {
        if (is_string($callback) && strpos($callback, '::') !== false) {
            $callback = explode('::', $callback, 2);
        }
        try {
            if (is_array($callback)) {
                if (!is_object($callback[0]) && !class_exists($callback[0], false)) {
                    return false;
                }
                $reflection = new ReflectionMethod($callback[0], $callback[1]);
            } elseif (is_object($callback) && !($callback instanceof Closure)) {
                $reflection = new ReflectionMethod($callback, '__invoke');
            } else {
                $reflection = new ReflectionFunction($callback);
            }
            $file = $reflection->getFileName();
            return $file ? realpath($file) : false;
        } catch (ReflectionException | TypeError $error) {
            return false;
        }
    }

    /** Match standard plugin roots, including symlinked installs. */
    private function legacy_callback_origin($file, $roots) {
        if (!$file) {
            return 'unclassified';
        }
        $path = wp_normalize_path($file);
        foreach ($roots as $root) {
            if (strpos($path, $root) === 0) {
                return 'known_source';
            }
        }
        return 'possible_external';
    }

    /**
     * Switch public SEO output to Praison AI SEO after verifying the migration.
     *
     * ## OPTIONS
     *
     * <plugin-file>
     * : Active source plugin path relative to the plugins directory.
     *
     * [--apply]
     * : Perform the switch. Without this flag, preview the operation.
     *
     * ## EXAMPLES
     *
     *     wp aiseo migrate switch wordpress-seo/wp-seo.php --user=admin
     *     wp aiseo migrate switch wordpress-seo/wp-seo.php --apply --user=admin
     */
    public function switch_output($args, $assoc_args) {
        $this->cutover('switch', $args[0], !empty($assoc_args['apply']));
    }

    /**
     * Return public SEO output to the source recorded by migrate switch.
     *
     * ## OPTIONS
     *
     * [--apply]
     * : Reactivate the source and keep Praison AI SEO in standby.
     *
     * ## EXAMPLES
     *
     *     wp aiseo migrate rollback --apply --user=admin
     */
    public function rollback($args, $assoc_args) {
        $this->cutover('rollback', '', !empty($assoc_args['apply']));
    }

    /**
     * Clear the cutover record after restoring the source.
     *
     * ## OPTIONS
     *
     * [--apply]
     * : Clear the cutover record. Preserves all plugin SEO data.
     *
     * ## EXAMPLES
     *
     *     wp aiseo migrate cleanup --apply --user=admin
     */
    public function cleanup($args, $assoc_args) {
        $this->cutover('cleanup', '', !empty($assoc_args['apply']));
    }

    private function cutover($operation, $source, $apply) {
        $this->require_user();
        require_once __DIR__ . '/class-aiseo-migration-cutover.php';
        $result = AISEO_Migration_Cutover::run($operation, $source, $apply);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        $prefix = $apply ? 'Completed' : 'Preview (no changes)';
        WP_CLI::log(sprintf('%s: %s for %s.', $prefix, $result['status'], $result['source']));
        if ($operation !== 'cleanup') {
            WP_CLI::log('Check representative public URLs and clear any site or edge page cache after changing output.');
        }
    }

    /**
     * Preview a migration or explicitly apply it.
     *
     * ## OPTIONS
     *
     * <source>
     * : Source slug reported by preflight (excluding praison, which uses the legacy importer).
     *
     * [--dry-run]
     * : Preview without writes. This is the default.
     *
     * [--apply]
     * : Write the transferred fields.
     *
     * [--snapshot=<file>]
     * : With --apply, export the configured database to a new SQL file before changing metadata. Use a private directory outside the web root.
     *
     * [--post-type=<type>]
     * : Public post type to import. Defaults to all public types.
     *
     * [--limit=<number>]
     * : Maximum number of source posts to process. Use -1 for all (the default).
     *
     * [--batch-size=<number>]
     * : Process one batch of 1 to 250 source posts. Omit a positive limit and other migration scopes.
     *
     * [--after-id=<id>]
     * : Resume after the next_after_id from the last batch. Requires --batch-size.
     *
     * [--overwrite]
     * : Replace existing values for supported fields.
     *
     * [--published-only]
     * : Restrict the post scope to publish status.
     *
     * [--only-fields=<keys>]
     * : Limit migration to a comma-separated list of supported post fields.
     *
     * [--skip-posts]
     * : Import only the selected non-post scopes.
     *
     * [--include-terms]
     * : Include supported taxonomy metadata.
     *
     * [--include-templates]
     * : Include supported default templates.
     *
     * [--include-authors]
     * : Include supported author archive metadata on a single site (Yoast or Rank Math).
     *
     * [--include-settings]
     * : Include supported site identity, homepage metadata, verification codes and indexing rules.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp aiseo migrate run yoast --user=admin
     *     wp aiseo migrate run yoast --apply --batch-size=200 --format=json --user=admin
     */
    public function run($args, $assoc_args) {
        $apply = !empty($assoc_args['apply']);
        if ($apply && !empty($assoc_args['dry-run'])) {
            WP_CLI::error('Choose either --apply or --dry-run.');
        }
        if (!$apply && isset($assoc_args['snapshot'])) {
            WP_CLI::error('Use --snapshot with --apply. A preview writes no files.');
        }
        $this->run_metadata($args, $assoc_args, !$apply);
    }

    /**
     * Compare transferable source post metadata with saved AISEO fields without writing.
     *
     * ## OPTIONS
     *
     * <source>
     * : Source slug from migration preflight.
     *
     * [--post-type=<type>]
     * : Restrict the comparison to a public post type.
     *
     * [--published-only]
     * : Restrict the comparison to published posts.
     *
     * [--only-fields=<keys>]
     * : Compare a comma-separated list of supported post fields.
     *
     * [--batch-size=<number>]
     * : Compare one batch of 1 to 250 source posts.
     *
     * [--after-id=<id>]
     * : Resume after the next_after_id returned by the previous batch.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp aiseo migrate verify yoast --published-only --user=admin
     *     wp aiseo migrate verify yoast --batch-size=200 --format=json --user=admin
     */
    public function verify($args, $assoc_args) {
        $result = $this->get_metadata_report($args, $assoc_args, true);
        $labels = array(
            'changed' => 'missing',
            'unchanged' => 'matching',
            'preserved' => 'different',
            'review' => 'manual_review',
            'failed' => 'failed',
        );
        $comparison = array();
        $totals = array_fill_keys($labels, 0);
        foreach ($result['fields'] as $field => $outcomes) {
            foreach ($outcomes as $outcome => $count) {
                $label = $labels[$outcome];
                $comparison[$field][$label] = $count;
                $totals[$label] += $count;
            }
        }
        if (($assoc_args['format'] ?? 'table') === 'json') {
            $examples = array();
            foreach ($result['examples'] as $outcome => $items) {
                $examples[$labels[$outcome]] = $items;
            }
            $review_items = $result['review_items'] ?? array();
            foreach ($review_items as &$item) {
                $item['outcome'] = $labels[$item['outcome']];
            }
            unset($item);
            WP_CLI::line(wp_json_encode(array(
                'fields' => $comparison,
                'totals' => $totals,
                'has_more' => $result['has_more'] ?? false,
                'next_after_id' => $result['next_after_id'] ?? null,
                'examples' => $examples,
                'review_items' => $review_items,
            )));
            return;
        }
        $this->print_outcomes($comparison);
        WP_CLI::log(sprintf('Matching fields: %d. Missing: %d. Different: %d. Manual review: %d. Failed checks: %d.',
            $totals['matching'], $totals['missing'], $totals['different'], $totals['manual_review'], $totals['failed']));
        $this->print_cursor($result);
    }

    /** Run migration tools through the same importer and permission checks. */
    private function get_metadata_report($args, $assoc_args, $dry_run) {
        $this->require_user();
        $source = sanitize_key($args[0]);
        $sources = AISEO_Import_Export::metadata_sources();
        if (!in_array($source, $sources, true)) {
            WP_CLI::error('Choose one of these source slugs: ' . implode(', ', $sources) . '.');
        }
        $options = array(
            'post_type' => sanitize_key($assoc_args['post-type'] ?? 'any'),
            'limit' => $this->get_limit($assoc_args),
            'overwrite' => !empty($assoc_args['overwrite']),
            'dry_run' => $dry_run,
            'report' => true,
            'published_only' => !empty($assoc_args['published-only']),
            'only_fields' => isset($assoc_args['only-fields']) ? array_map('trim', explode(',', $assoc_args['only-fields'])) : null,
            'skip_posts' => !empty($assoc_args['skip-posts']),
            'include_terms' => !empty($assoc_args['include-terms']),
            'include_templates' => !empty($assoc_args['include-templates']),
            'include_authors' => !empty($assoc_args['include-authors']),
            'include_settings' => !empty($assoc_args['include-settings']),
        );
        if (isset($assoc_args['batch-size'])) {
            $options['batch_size'] = $this->integer_option($assoc_args, 'batch-size', 1, 250);
        }
        if (isset($assoc_args['after-id'])) {
            $options['after_id'] = $this->integer_option($assoc_args, 'after-id', 0);
        }

        if (($assoc_args['format'] ?? 'table') === 'table' && !isset($options['batch_size']) && empty($options['skip_posts'])) {
            $options['progress'] = static function ($count) {
                WP_CLI::log(sprintf('Scanned %d source posts.', $count));
            };
        }
        $snapshot = isset($assoc_args['snapshot']) ? $this->create_database_snapshot($assoc_args['snapshot']) : null;
        $result = (new AISEO_Import_Export())->import_from($source, $options);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        if ($snapshot !== null) {
            $result['snapshot'] = $snapshot;
        }
        return $result;
    }

    /** Make an optional, private database recovery point before attempting a migration. */
    private function create_database_snapshot($requested) {
        if (!current_user_can('manage_options') || (is_multisite() && !is_super_admin())) {
            WP_CLI::error('Use a site administrator or multisite super administrator to export a database snapshot.');
        }
        $directory = realpath(dirname($requested));
        $name = basename($requested);
        $permissions = $directory === false ? false : fileperms($directory);
        if ($permissions === false || substr($name, -4) !== '.sql' || !is_dir($directory) || ($permissions & 0077) !== 0) {
            WP_CLI::error('Choose a new .sql file in a private directory with mode 0700.');
        }

        $uploads = wp_get_upload_dir();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare the raw server filesystem path after resolving it with realpath.
        $document_root = $_SERVER['DOCUMENT_ROOT'] ?? '';
        foreach (array(ABSPATH, WP_CONTENT_DIR, $document_root, $uploads['basedir'] ?? '') as $public_root) {
            $public_path = $public_root !== '' ? realpath($public_root) : false;
            if ($public_path !== false && strpos(trailingslashit(wp_normalize_path($directory)), trailingslashit(wp_normalize_path($public_path))) === 0) {
                WP_CLI::error('Store the snapshot outside the web and WordPress directories.');
            }
        }

        $destination = $directory . DIRECTORY_SEPARATOR . $name;
        if (file_exists($destination) || is_link($destination)) {
            WP_CLI::error('The requested snapshot file already exists.');
        }
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        $filesystem = new WP_Filesystem_Direct(null);
        $temp = tempnam($directory, '.aiseo-snapshot-');
        if ($temp === false || dirname($temp) !== $directory || !$filesystem->chmod($temp, 0600)) {
            if ($temp !== false) {
                wp_delete_file($temp);
            }
            WP_CLI::error('Could not create a private database snapshot file.');
        }

        try {
            $command = 'db export ' . escapeshellarg($temp) . ' --single-transaction --quick --skip-lock-tables';
            $result = WP_CLI::runcommand($command, array('return' => 'all', 'exit_error' => false));
            clearstatcache(true, $temp);
            // Publish without replacing a file created since the initial path check.
            $written = $result->return_code === 0 && filesize($temp) > 0 && link($temp, $destination);
        } finally {
            wp_delete_file($temp);
        }
        if (!$written) {
            WP_CLI::error('The database snapshot could not be created. Check the destination and run wp db export separately to diagnose the database client.');
        }
        return $destination;
    }

    /** Print the import or preview report. */
    private function run_metadata($args, $assoc_args, $dry_run) {
        $result = $this->get_metadata_report($args, $assoc_args, $dry_run);
        if (($assoc_args['format'] ?? 'table') === 'json') {
            WP_CLI::line(wp_json_encode($result));
            return;
        }
        if (isset($result['snapshot'])) {
            WP_CLI::log('Database snapshot: ' . $result['snapshot']);
        }
        $this->print_outcomes($result['fields']);
        if ($result['unsupported']) {
            WP_CLI::warning('Unsupported data: ' . implode(', ', $result['unsupported']) . '.');
        }
        WP_CLI::log(sprintf('%s posts: %d, terms: %d, templates: %d, authors: %d, settings: %d. Posts skipped: %d, posts failed: %d.',
            $result['dry_run'] ? 'Planned' : 'Imported', $result['success'], $result['terms'], $result['templates'],
            $result['authors'], $result['settings'], $result['skipped'], $result['failed']));
        $this->print_cursor($result);
    }

    /** Print field outcomes shared by the migration and verification views. */
    private function print_outcomes($fields) {
        $rows = array();
        foreach ($fields as $field => $outcomes) {
            foreach ($outcomes as $outcome => $count) {
                $rows[] = array('field' => $field, 'outcome' => $outcome, 'count' => $count);
            }
        }
        if ($rows) {
            WP_CLI\Utils\format_items('table', $rows, array('field', 'outcome', 'count'));
        }
    }

    /** Show how to continue with an unchanged migration scope. */
    private function print_cursor($result) {
        if (!empty($result['has_more'])) {
            WP_CLI::log(sprintf('More source posts remain. Repeat with --after-id=%d and the same batch options.', $result['next_after_id']));
        }
    }

    /** Keep operating-system access separate from the WordPress actor. */
    private function require_user() {
        if (!get_current_user_id()) {
            WP_CLI::error('Supply --user=<id|login|email> for a WordPress user who can edit the affected posts. Non-post migration scopes require a site administrator.');
        }
    }

    /** Keep the all-posts sentinel and reject ambiguous values. */
    private function get_limit($assoc_args) {
        if (!isset($assoc_args['limit']) || (string) $assoc_args['limit'] === '-1') {
            return -1;
        }
        return $this->integer_option($assoc_args, 'limit', 1);
    }

    /** Parse numeric options without silently changing invalid input. */
    private function integer_option($assoc_args, $name, $minimum, $maximum = PHP_INT_MAX) {
        $value = filter_var($assoc_args[$name], FILTER_VALIDATE_INT, array('options' => array(
            'min_range' => $minimum,
            'max_range' => $maximum,
        )));
        if ($value === false) {
            WP_CLI::error(sprintf('Invalid --%s value. See this command’s help for allowed values.', $name));
        }
        return $value;
    }

    /**
     * Export AISEO metadata to JSON
     *
     * ## OPTIONS
     *
     * [--post-type=<type>]
     * : Post type to export
     * ---
     * default: post
     * ---
     *
     * [--output=<file>]
     * : Output file path (optional, prints to stdout if not specified)
     *
     * [--batch-size=<number>]
     * : Export one batch of 1 to 250 posts, as a site administrator.
     *
     * [--after-id=<id>]
     * : Resume after the next_after_id from the previous backup part. Requires --batch-size.
     *
     * ## EXAMPLES
     *
     *     wp aiseo export json --user=admin
     *     wp aiseo export json --post-type=page --user=admin
     *     wp aiseo export json --output=aiseo-export.json --user=admin
     *     wp aiseo export json --user=admin --post-type=any --batch-size=200 --output=aiseo-part-001.json
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function json($args, $assoc_args) {
        $this->export('json', $assoc_args);
    }

    /**
     * Export AISEO metadata to CSV
     *
     * ## OPTIONS
     *
     * [--post-type=<type>]
     * : Post type to export
     * ---
     * default: post
     * ---
     *
     * [--output=<file>]
     * : Output file path (optional, prints to stdout if not specified)
     *
     * ## EXAMPLES
     *
     *     wp aiseo export csv --user=admin
     *     wp aiseo export csv --post-type=page --user=admin
     *     wp aiseo export csv --output=aiseo-export.csv --user=admin
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function csv($args, $assoc_args) {
        $this->export('csv', $assoc_args);
    }

    /** Write only the payload to stdout so it can be piped and parsed. */
    private function export($format, $assoc_args) {
        $this->require_user();
        $options = array('post_type' => sanitize_key($assoc_args['post-type'] ?? 'post'));
        if (isset($assoc_args['batch-size'])) {
            $options['batch_size'] = $this->integer_option($assoc_args, 'batch-size', 1, AISEO_Import_Export::MAX_MIGRATION_BATCH);
        }
        if (isset($assoc_args['after-id'])) {
            $options['after_id'] = $this->integer_option($assoc_args, 'after-id', 0);
        }
        $result = (new AISEO_Import_Export())->export_to($format, $options);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        $payload = $format === 'json' ? wp_json_encode($result, JSON_PRETTY_PRINT) : $result['csv'];
        if (!is_string($payload)) {
            WP_CLI::error('Could not encode export data.');
        }

        $output = $assoc_args['output'] ?? '';
        if ($output === '') {
            WP_CLI::line(rtrim($payload, "\n"));
            return;
        }
        if (isset($result['next_after_id'])) {
            if (file_exists($output) || is_link($output)) {
                WP_CLI::error(sprintf('Backup part %s already exists. Choose a new filename for each batch.', $output));
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem cannot open a local file exclusively without overwriting a concurrent export.
            $handle = fopen($output, 'xb');
            if (!$handle) {
                WP_CLI::error(sprintf('Could not create backup part at %s. Choose a new filename for each batch.', $output));
            }
            // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Finish the exclusive CLI write through its original handle.
            $written = fwrite($handle, $payload);
            $closed = fclose($handle);
            // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        } else {
            $written = file_put_contents($output, $payload);
            $closed = true;
        }
        if ($written !== strlen($payload) || !$closed) {
            WP_CLI::error(sprintf('Could not write the complete export to %s.', $output));
        }
        WP_CLI::success(sprintf('Exported %d posts to %s.', $result['post_count'], $output));
        $this->print_cursor($result);
    }

    /**
     * Import AISEO metadata from JSON file
     *
     * ## OPTIONS
     *
     * <file>
     * : JSON file to import
     *
     * [--overwrite]
     * : Overwrite existing metadata
     *
     * ## EXAMPLES
     *
     *     wp aiseo import json aiseo-export.json --user=admin
     *     wp aiseo import json aiseo-export.json --overwrite --user=admin
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function import_json($args, $assoc_args) {
        $this->require_user();
        $file = $args[0];
        $overwrite = !empty($assoc_args['overwrite']);
        
        if (!is_file($file) || !is_readable($file)) {
            WP_CLI::error(sprintf('File not found: %s', $file));
        }
        
        $json = file_get_contents($file);
        $data = is_string($json) ? json_decode($json, true) : null;

        if (!isset($data['posts']) || !is_array($data['posts'])) {
            WP_CLI::error('Invalid JSON file');
        }
        
        WP_CLI::log(sprintf('Importing from %s...', $file));
        WP_CLI::log(sprintf('Posts to import: %d', count($data['posts'])));
        WP_CLI::log(sprintf('Overwrite: %s', $overwrite ? 'Yes' : 'No'));
        WP_CLI::log('');
        
        $import_export = new AISEO_Import_Export();
        $result = $import_export->import_from_json($data, ['overwrite' => $overwrite]);
        
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        
        WP_CLI::success(sprintf(
            'Import complete. Success: %d, Skipped: %d, Failed: %d',
            $result['success'],
            $result['skipped'],
            $result['failed']
        ));
        
        if (!empty($result['errors'])) {
            WP_CLI::warning('Errors encountered:');
            foreach (array_slice($result['errors'], 0, 10) as $error) {
                WP_CLI::log('  - ' . $error);
            }
        }
    }
    
    /**
     * Import from Yoast SEO
     *
     * ## OPTIONS
     *
     * [--post-type=<type>]
     * : Post type to import
     * ---
     * default: post
     * ---
     *
     * [--limit=<number>]
     * : Limit number of posts
     * ---
     * default: -1
     * ---
     *
     * [--overwrite]
     * : Overwrite existing AISEO metadata
     *
     * ## EXAMPLES
     *
     *     wp aiseo import yoast --user=admin
     *     wp aiseo import yoast --post-type=page --user=admin
     *     wp aiseo import yoast --limit=100 --overwrite --user=admin
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function yoast($args, $assoc_args) {
        $this->import_legacy('yoast', 'Yoast', $assoc_args);
    }
    
    /**
     * Import from Rank Math
     *
     * ## OPTIONS
     *
     * [--post-type=<type>]
     * : Post type to import
     * ---
     * default: post
     * ---
     *
     * [--limit=<number>]
     * : Limit number of posts
     * ---
     * default: -1
     * ---
     *
     * [--overwrite]
     * : Overwrite existing AISEO metadata
     *
     * ## EXAMPLES
     *
     *     wp aiseo import rankmath --user=admin
     *     wp aiseo import rankmath --post-type=page --user=admin
     *     wp aiseo import rankmath --limit=100 --overwrite --user=admin
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function rankmath($args, $assoc_args) {
        $this->import_legacy('rankmath', 'Rank Math', $assoc_args);
    }
    
    /**
     * Import from All in One SEO (AIOSEO)
     *
     * ## OPTIONS
     *
     * [--post-type=<type>]
     * : Post type to import
     * ---
     * default: post
     * ---
     *
     * [--limit=<number>]
     * : Limit number of posts
     * ---
     * default: -1
     * ---
     *
     * [--overwrite]
     * : Overwrite existing AISEO metadata
     *
     * ## EXAMPLES
     *
     *     wp aiseo import aioseo --user=admin
     *     wp aiseo import aioseo --post-type=page --user=admin
     *     wp aiseo import aioseo --limit=100 --overwrite --user=admin
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function aioseo($args, $assoc_args) {
        $this->import_legacy('aioseo', 'AIOSEO', $assoc_args);
    }

    /**
     * Import from SEOPress
     *
     * ## OPTIONS
     *
     * [--post-type=<type>]
     * : Post type to import
     * ---
     * default: post
     * ---
     *
     * [--limit=<number>]
     * : Limit number of posts
     * ---
     * default: -1
     * ---
     *
     * [--overwrite]
     * : Overwrite existing AISEO metadata
     *
     * ## EXAMPLES
     *
     *     wp aiseo import seopress --user=admin
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Associative arguments
     */
    public function seopress($args, $assoc_args) {
        $this->import_legacy('seopress', 'SEOPress', $assoc_args);
    }
    /** Use the same migration engine as the new workflow, retaining existing command flags. */
    private function import_legacy($source, $label, $assoc_args) {
        $this->require_user();
        $result = (new AISEO_Import_Export())->import_from($source, array(
            'post_type' => sanitize_key($assoc_args['post-type'] ?? 'post'),
            'limit' => $this->get_limit($assoc_args),
            'overwrite' => !empty($assoc_args['overwrite']),
            'report' => true,
        ));
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }
        WP_CLI::success(sprintf('%s import complete. Success: %d, Skipped: %d, Failed: %d', $label, $result['success'], $result['skipped'], $result['failed']));
    }
}

// Register WP-CLI commands
WP_CLI::add_command('aiseo export json', array('AISEO_Import_Export_CLI', 'json'));
WP_CLI::add_command('aiseo export csv', array('AISEO_Import_Export_CLI', 'csv'));
WP_CLI::add_command('aiseo import json', ['AISEO_Import_Export_CLI', 'import_json']);
WP_CLI::add_command('aiseo import yoast', ['AISEO_Import_Export_CLI', 'yoast']);
WP_CLI::add_command('aiseo import rankmath', ['AISEO_Import_Export_CLI', 'rankmath']);
WP_CLI::add_command('aiseo import aioseo', ['AISEO_Import_Export_CLI', 'aioseo']);
WP_CLI::add_command('aiseo import seopress', ['AISEO_Import_Export_CLI', 'seopress']);
WP_CLI::add_command('aiseo import metadata', ['AISEO_Import_Export_CLI', 'metadata']);
WP_CLI::add_command('aiseo migrate preflight', array('AISEO_Import_Export_CLI', 'preflight'));
WP_CLI::add_command('aiseo migrate run', array('AISEO_Import_Export_CLI', 'run'));
WP_CLI::add_command('aiseo migrate verify', array('AISEO_Import_Export_CLI', 'verify'));
WP_CLI::add_command('aiseo migrate switch', array('AISEO_Import_Export_CLI', 'switch_output'));
WP_CLI::add_command('aiseo migrate rollback', array('AISEO_Import_Export_CLI', 'rollback'));
WP_CLI::add_command('aiseo migrate cleanup', array('AISEO_Import_Export_CLI', 'cleanup'));
