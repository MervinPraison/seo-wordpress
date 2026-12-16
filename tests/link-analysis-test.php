<?php
/** Run on a disposable install using wp eval-file. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
$checks = 0;
$verify = static function ($content, $inside, $outside, $followed) use (&$checks) {
    $result = AISEO_Link_Index::analysis_counts($content);
    if ($result !== array('internal' => $inside, 'external' => $outside, 'followed' => $followed)) {
        throw new RuntimeException('Unexpected link counts for ' . $content . ' ' . wp_json_encode($result));
    }
    ++$checks;
};
$verify('<a href="/one">1</a><a href="two">2</a>', 2, 0, 0);
$verify('<a href="//external.example/about">About</a>', 0, 1, 1);
$verify('<a href="https://external.example/?source=' . home_url('/') . '">Source</a>', 0, 1, 1);
$verify('<a href="https://external.example/nofollow">Guide</a>', 0, 1, 1);
$verify('<a href="https://external.example/" rel="ugc NOFOLLOW">Comment</a>', 0, 1, 0);
$verify('<a rel="sponsored" href="https://external.example/">Offer</a>', 0, 1, 0);
$verify('<a href="#toc">Top</a><a href="tel:123">Call</a><a href="mailto:test@example.com">Mail</a>', 0, 0, 0);
$verify('<a href="/post#1"></a><a href="/post#2"></a>', 1, 0, 0);
$verify('<a href="https://external.example/post#1"></a><a href="https://external.example/post#2" rel="nofollow"></a>', 0, 1, 1);
$verify('<a data-href="/unused">Text</a><!-- <a href="/draft">Draft</a> -->', 0, 0, 0);
$verify('<script>var t=\'<a href="/js">\';</script><textarea><a href="/x"></a></textarea>', 0, 0, 0);
$verify('[et_pb_button button_url="/pricing/"][et_pb_blurb link_url="https://external.example/news/"]', 1, 1, 1);
$verify('[[et_pb_button button_url="/example/"]]', 0, 0, 0);
$verify('<a href="' . home_url('/news/') . '">News</a>', 1, 0, 0);
WP_CLI::success($checks . ' link analysis checks passed.');
