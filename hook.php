<?php

/**
 * APCON plugin - install / uninstall.
 */

use GlpiPlugin\Apcon\Profile;
use GlpiPlugin\Apcon\Connector;

function plugin_apcon_install()
{
    global $DB;

    $charset = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC";

    if (!$DB->tableExists('glpi_plugin_apcon_connectors')) {
        $DB->doQuery("CREATE TABLE `glpi_plugin_apcon_connectors` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL,
            `comment` text,
            `entities_id` int unsigned NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 1,
            `base_url` varchar(1000) DEFAULT NULL,
            `auth_type` varchar(20) NOT NULL DEFAULT 'none',
            `auth_param` varchar(255) DEFAULT NULL,
            `auth_secret` text,
            `auth_user` varchar(255) DEFAULT NULL,
            `auth_pass` text,
            `itemtypes` text,
            `notify_email` varchar(255) DEFAULT NULL,
            `is_active` tinyint NOT NULL DEFAULT 1,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `is_active` (`is_active`),
            KEY `entities_id` (`entities_id`)
        ) $charset");
    }

    if (!$DB->tableExists('glpi_plugin_apcon_endpoints')) {
        $DB->doQuery("CREATE TABLE `glpi_plugin_apcon_endpoints` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `plugin_apcon_connectors_id` int unsigned NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL,
            `http_method` varchar(10) NOT NULL DEFAULT 'GET',
            `response_format` varchar(10) NOT NULL DEFAULT 'auto',
            `path` varchar(1000) DEFAULT NULL,
            `body_template` text,
            `mapping` longtext,
            `cache_ttl` int unsigned NOT NULL DEFAULT 86400,
            `cron_enabled` tinyint NOT NULL DEFAULT 0,
            `notify_enabled` tinyint NOT NULL DEFAULT 0,
            `notify_field` varchar(255) DEFAULT NULL,
            `notify_op` varchar(20) DEFAULT NULL,
            `notify_value` varchar(255) DEFAULT NULL,
            `sort_order` int unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `connector` (`plugin_apcon_connectors_id`),
            KEY `cron_enabled` (`cron_enabled`)
        ) $charset");
    }

    if (!$DB->tableExists('glpi_plugin_apcon_results')) {
        $DB->doQuery("CREATE TABLE `glpi_plugin_apcon_results` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `plugin_apcon_endpoints_id` int unsigned NOT NULL DEFAULT 0,
            `itemtype` varchar(100) NOT NULL,
            `items_id` int unsigned NOT NULL DEFAULT 0,
            `payload` longtext,
            `http_status` int NOT NULL DEFAULT 0,
            `alert_hash` varchar(64) DEFAULT NULL,
            `fetched_at` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`plugin_apcon_endpoints_id`, `itemtype`, `items_id`),
            KEY `target` (`itemtype`, `items_id`)
        ) $charset");
    }

    if (!$DB->tableExists('glpi_plugin_apcon_logs')) {
        $DB->doQuery("CREATE TABLE `glpi_plugin_apcon_logs` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `plugin_apcon_endpoints_id` int unsigned NOT NULL DEFAULT 0,
            `itemtype` varchar(100) DEFAULT NULL,
            `items_id` int unsigned NOT NULL DEFAULT 0,
            `action` varchar(20) NOT NULL DEFAULT 'fetch',
            `http_status` int NOT NULL DEFAULT 0,
            `is_ok` tinyint NOT NULL DEFAULT 1,
            `level` varchar(20) NOT NULL DEFAULT 'info',
            `message` text,
            `users_id` int unsigned NOT NULL DEFAULT 0,
            `is_read` tinyint NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `target` (`itemtype`, `items_id`),
            KEY `action` (`action`),
            KEY `date_creation` (`date_creation`)
        ) $charset");
    }

    // --- upgrades for already-installed instances ---
    if ($DB->tableExists('glpi_plugin_apcon_endpoints')
        && !$DB->fieldExists('glpi_plugin_apcon_endpoints', 'response_format')) {
        $DB->doQuery("ALTER TABLE `glpi_plugin_apcon_endpoints`
            ADD COLUMN `response_format` varchar(10) NOT NULL DEFAULT 'auto' AFTER `http_method`");
    }

    // CRON task: refresh cron-enabled endpoints. Frequency is admin-configurable
    // in Setup > Automatic actions.
    \CronTask::Register(
        Connector::class,
        'apconRefresh',
        HOUR_TIMESTAMP,
        ['comment' => 'APCON: cykliczne odpytywanie API i alerty', 'mode' => \CronTask::MODE_EXTERNAL]
    );

    Profile::createFirstAccess();
    Profile::initProfile();

    return true;
}

function plugin_apcon_uninstall()
{
    global $DB;

    \CronTask::unregister('apcon');

    foreach (['glpi_plugin_apcon_logs', 'glpi_plugin_apcon_results', 'glpi_plugin_apcon_endpoints', 'glpi_plugin_apcon_connectors'] as $t) {
        if ($DB->tableExists($t)) {
            $DB->doQuery("DROP TABLE `$t`");
        }
    }

    foreach (['plugin_apcon_connector', 'plugin_apcon_use'] as $right) {
        $DB->delete('glpi_profilerights', ['name' => $right]);
    }

    return true;
}
