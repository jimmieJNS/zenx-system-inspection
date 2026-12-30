<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX System Inspection — default-install baseline.
 * Factual inventory of a default Zen Cart install (install SQL
 * table/admin-page/configuration-group lists and shipped module,
 * template and bundled-plugin folders), used to diff a store against
 * a vanilla install. The constants hold the 2.2.2/2.2.3 inventory;
 * the *ForVersion() methods trim it to the running Zen Cart version
 * (2.0.0-2.2.3) so older stores are not flagged for core items that
 * did not exist yet (e.g. featured_categories arrived in 2.1).
 * Original zenX code; no third-party plugin code or lists are
 * reproduced.
 */
class ZenxSystemInspectionBaseline
{
    public const BASELINE_VERSION = '2.2.2 / 2.2.3';

    public const CORE_TABLES = [
        'address_book', 'address_format', 'admin', 'admin_activity_log', 'admin_expired_tokens',
        'admin_menus', 'admin_notifications', 'admin_pages', 'admin_pages_to_profiles', 'admin_profiles',
        'authorizenet', 'banners', 'banners_history', 'categories', 'categories_description',
        'configuration', 'configuration_group', 'count_product_views', 'counter', 'counter_history',
        'countries', 'coupon_email_track', 'coupon_gv_customer', 'coupon_gv_queue', 'coupon_redeem_track',
        'coupon_referrers', 'coupon_restrict', 'coupons', 'coupons_description', 'currencies',
        'customer_groups', 'customer_password_reset_tokens', 'customers', 'customers_auth_tokens',
        'customers_basket', 'customers_basket_attributes', 'customers_info', 'customers_to_groups',
        'db_cache', 'email_archive', 'ezpages', 'ezpages_content', 'featured', 'featured_categories',
        'files_uploaded', 'geo_zones', 'get_terms_to_filter', 'group_pricing', 'languages', 'layout_boxes',
        'manufacturers', 'manufacturers_info', 'media_clips', 'media_manager', 'media_to_products',
        'media_types', 'meta_tags_categories_description', 'meta_tags_products_description', 'music_genre',
        'newsletters', 'orders', 'orders_products', 'orders_products_attributes', 'orders_products_download',
        'orders_status', 'orders_status_history', 'orders_total', 'paypal', 'paypal_payment_status',
        'paypal_payment_status_history', 'paypal_session', 'plugin_control', 'plugin_control_versions',
        'plugin_groups', 'plugin_groups_description', 'product_music_extra', 'product_type_layout',
        'product_types', 'product_types_to_category', 'products', 'products_additional_images',
        'products_attributes', 'products_attributes_download', 'products_description',
        'products_discount_quantity', 'products_notifications', 'products_options', 'products_options_types',
        'products_options_values', 'products_options_values_to_products_options', 'products_to_categories',
        'project_version', 'project_version_history', 'query_builder', 'record_artists',
        'record_artists_info', 'record_company', 'record_company_info', 'reviews', 'reviews_description',
        'salemaker_sales', 'sessions', 'specials', 'tax_class', 'tax_rates', 'tax_rates_description',
        'template_select', 'upgrade_exceptions', 'whos_online', 'zones', 'zones_to_geo_zones',
    ];

    /** Tables created by plugins bundled with Zen Cart itself. */
    public const BUNDLED_TABLES = [
        'paypal_webhooks', 'products_options_stock', 'products_options_stock_attributes',
        'products_options_stock_names', 'products_with_attributes_stock',
    ];

    public const CORE_ADMIN_PAGES = [
        'adminlogs', 'attributes', 'banners', 'categories', 'categoriesProductListing', 'configAllListing',
        'configAttributes', 'configCreditCards', 'configCustomerDetails', 'configDefinePageStatus',
        'configEmail', 'configEzPagesSettings', 'configFeaturedListing', 'configGvCoupons',
        'configGzipCompression', 'configImages', 'configIndexListing', 'configLayoutSettings',
        'configLogging', 'configMaximumValues', 'configMinimumValues', 'configMyStore', 'configNewListing',
        'configProductInfo', 'configProductListing', 'configRegulations', 'configSessions', 'configShipping',
        'configStock', 'configWebsiteMaintenance', 'countries', 'couponAdmin', 'couponReferrers',
        'couponRestrict', 'currencies', 'customerGroups', 'customers', 'definePagesEditor',
        'developersToolKit', 'downloads', 'ezpages', 'featured', 'featured_categories', 'geoZones',
        'groupPricing', 'gvMail', 'gvQueue', 'gvSent', 'invoice', 'languages', 'layoutController', 'mail',
        'manufacturers', 'mediaManager', 'mediaTypes', 'musicGenre', 'newsletters', 'optionNameSorter',
        'optionNames', 'optionValueSorter', 'optionValues', 'orderTotal', 'orders', 'ordersStatus',
        'packingslip', 'payment', 'paypal', 'plugins', 'priceManager', 'product', 'productTypes',
        'productsExpected', 'productsToCategories', 'profiles', 'recordArtists', 'recordCompanies',
        'reportCustomers', 'reportLowStock', 'reportProductsSold', 'reportProductsViewed', 'reportReferrals',
        'reviews', 'salemaker', 'server', 'shipping', 'specials', 'sqlPatch', 'storeManager', 'taxClasses',
        'taxRates', 'templateSelect', 'users', 'whosOnline', 'zones',
    ];

    /** Admin pages registered by plugins bundled with Zen Cart itself. */
    public const BUNDLED_ADMIN_PAGES = [
        'catalogOptionsStock', 'catalogOptionsStockViewAll', 'configOptionsStock', 'convertSBA2POSM',
        'localizationOptionsStock', 'reportsOptionsStock', 'system_inspection', 'toolsDisplayLogs',
        'toolsOptionsStockDupModels', 'toolsScanForImages',
    ];

    /** configuration_group_id => title in a default install. */
    public const CORE_CONFIG_GROUPS = [
        1 => 'My Store',
        2 => 'Minimum Values',
        3 => 'Maximum Values',
        4 => 'Images',
        5 => 'Customer Details',
        6 => 'Module Options',
        7 => 'Shipping/Packaging',
        8 => 'Product Listing',
        9 => 'Stock',
        10 => 'Logging',
        11 => 'Regulations',
        12 => 'Email',
        13 => 'Attribute Settings',
        14 => 'GZip Compression',
        15 => 'Sessions',
        16 => 'GV Coupons',
        17 => 'Credit Cards',
        18 => 'Product Info',
        19 => 'Layout Settings',
        20 => 'Website Maintenance',
        21 => 'New Listing',
        22 => 'Featured Listing',
        23 => 'All Listing',
        24 => 'Index Listing',
        25 => 'Define Page Status',
        30 => 'EZ-Pages Settings',
    ];

    public const CORE_SHIPPING_MODULES = [
        'flat', 'freeoptions', 'freeshipper', 'item', 'perweightunit', 'storepickup', 'table', 'zones',
    ];

    public const CORE_PAYMENT_MODULES = [
        'authorizenet', 'authorizenet_aim', 'cod', 'freecharger', 'moneyorder', 'paypal', 'paypaldp',
        'paypalwpp',
    ];

    public const CORE_ORDER_TOTAL_MODULES = [
        'ot_cod_fee', 'ot_coupon', 'ot_group_pricing', 'ot_gv', 'ot_loworderfee', 'ot_shipping',
        'ot_subtotal', 'ot_tax', 'ot_total',
    ];

    /** Module codes delivered by plugins bundled with Zen Cart itself. */
    public const BUNDLED_MODULES = [
        'shipping' => [],
        'payment' => ['paypalr'],
        'order_total' => [],
    ];

    public const BUNDLED_PLUGINS = [
        'DisplayLogs', 'POSM', 'PayPalRestful', 'ScanAdditionalImages', 'SystemInspection',
    ];

    public const CORE_TEMPLATES = [
        'classic', 'responsive_classic', 'template_default',
    ];

    /** Running Zen Cart version as [major, minor, patch], e.g. [2,0,0]. */
    public static function zcVersionParts(): array
    {
        $major = defined('PROJECT_VERSION_MAJOR') ? (int)PROJECT_VERSION_MAJOR : 2;
        $minor = defined('PROJECT_VERSION_MINOR') ? (string)PROJECT_VERSION_MINOR : '2.3';
        $parts = array_map('intval', explode('.', $minor));
        return [$major, $parts[0] ?? 0, $parts[1] ?? 0];
    }

    private static function atLeast(int $minor): bool
    {
        $v = self::zcVersionParts();
        return $v[0] > 2 || ($v[0] === 2 && $v[1] >= $minor);
    }

    public static function baselineVersion(): string
    {
        $v = self::zcVersionParts();
        return $v[0] . '.' . $v[1] . '.' . $v[2];
    }

    /** Core tables for the running version: admin_expired_tokens and
     *  featured_categories arrived in 2.1; customers_auth_tokens,
     *  products_additional_images and tax_rates_description in 2.2. */
    public static function coreTables(): array
    {
        $drop = [];
        if (!self::atLeast(1)) $drop = array_merge($drop, ['admin_expired_tokens', 'featured_categories']);
        if (!self::atLeast(2)) $drop = array_merge($drop, ['customers_auth_tokens', 'products_additional_images', 'tax_rates_description']);
        return array_values(array_diff(self::CORE_TABLES, $drop));
    }

    public static function bundledTables(): array
    {
        // POSM (products_options_stock*) bundled from 2.1, PayPalRestful
        // (paypal_webhooks) from 2.2.
        $drop = [];
        if (!self::atLeast(1)) $drop = array_merge($drop, ['products_options_stock', 'products_options_stock_attributes', 'products_options_stock_names', 'products_with_attributes_stock']);
        if (!self::atLeast(2)) $drop[] = 'paypal_webhooks';
        return array_values(array_diff(self::BUNDLED_TABLES, $drop));
    }

    /** Core admin pages: featured_categories from 2.1; pageRegistration
     *  was registered on 2.0/2.1 and removed in 2.2. */
    public static function coreAdminPages(): array
    {
        $pages = self::CORE_ADMIN_PAGES;
        if (!self::atLeast(1)) $pages = array_values(array_diff($pages, ['featured_categories']));
        if (!self::atLeast(2)) $pages[] = 'pageRegistration';
        return $pages;
    }

    public static function bundledAdminPages(): array
    {
        // POSM + SystemInspection bundled from 2.1, ScanAdditionalImages
        // from 2.2; DisplayLogs is bundled on every 2.x.
        $drop = [];
        if (!self::atLeast(1)) $drop = array_merge($drop, ['catalogOptionsStock', 'catalogOptionsStockViewAll', 'configOptionsStock', 'convertSBA2POSM', 'localizationOptionsStock', 'reportsOptionsStock', 'system_inspection', 'toolsOptionsStockDupModels']);
        if (!self::atLeast(2)) $drop[] = 'toolsScanForImages';
        return array_values(array_diff(self::BUNDLED_ADMIN_PAGES, $drop));
    }

    public static function bundledModules(): array
    {
        $modules = self::BUNDLED_MODULES;
        if (!self::atLeast(2)) $modules['payment'] = array_values(array_diff($modules['payment'] ?? [], ['paypalr']));
        return $modules;
    }

    public static function bundledPlugins(): array
    {
        $drop = [];
        if (!self::atLeast(1)) $drop = array_merge($drop, ['POSM', 'SystemInspection']);
        if (!self::atLeast(2)) $drop = array_merge($drop, ['PayPalRestful', 'ScanAdditionalImages']);
        return array_values(array_diff(self::BUNDLED_PLUGINS, $drop));
    }
}
