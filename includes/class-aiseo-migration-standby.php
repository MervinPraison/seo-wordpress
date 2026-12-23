<?php
/**
 * Keep a detected source SEO plugin in charge until the site owner switches.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Migration_Standby {
    const OPTION = 'aiseo_migration_standby';
    const SOURCES = array(
        'wordpress-seo/wp-seo.php' => array('Yoast SEO', 'WPSEO_VERSION'),
        'wordpress-seo-premium/wp-seo-premium.php' => array('Yoast SEO Premium', 'WPSEO_PREMIUM_VERSION'),
        'seo-by-rank-math/rank-math.php' => array('Rank Math', 'RANK_MATH_VERSION'),
        'all-in-one-seo-pack/all_in_one_seo_pack.php' => array('All in One SEO', 'AIOSEO_VERSION'),
        'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => array('All in One SEO', 'AIOSEO_VERSION'),
        'wp-seopress/seopress.php' => array('SEOPress', 'SEOPRESS_VERSION'),
        'autodescription/autodescription.php' => array('The SEO Framework', 'THE_SEO_FRAMEWORK_VERSION'),
        'slim-seo/slim-seo.php' => array('Slim SEO', 'SLIM_SEO_VER'),
        'smartcrawl-seo/wpmu-dev-seo.php' => array('SmartCrawl', 'SMARTCRAWL_VERSION'),
        'wpmu-dev-seo/wpmu-dev-seo.php' => array('SmartCrawl', 'SMARTCRAWL_VERSION'),
        'surerank/surerank.php' => array('SureRank', 'SURERANK_VERSION'),
    );

    /** Find active source plugins, including network activation and renamed installations. */
    public static function sources() {
        $active = (array) get_option('active_plugins', array());
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', array())));
        }
        $names = array();
        foreach (self::SOURCES as $file => $source) {
            if (defined($source[1]) || in_array($file, $active, true)) {
                $names[$source[0]] = $source[0];
            }
        }
        return array_values($names);
    }

    public static function active() {
        return (string) get_option(self::OPTION, '0') === '1' && (bool) self::sources();
    }
}
