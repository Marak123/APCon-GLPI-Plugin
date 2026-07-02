<?php

/**
 * APCON plugin for GLPI 11
 * Configurable integrations with external REST/JSON APIs for assets:
 * fetch data (warranty, ship date...), write it into GLPI fields, send data out,
 * on demand or on a CRON schedule, with optional notifications/alerts.
 */

define('PLUGIN_APCON_VERSION', '1.1.0');

use Glpi\Plugin\Hooks;
use GlpiPlugin\Apcon\Menu;
use GlpiPlugin\Apcon\Profile;
use GlpiPlugin\Apcon\Connector;
use GlpiPlugin\Apcon\Endpoint;
use GlpiPlugin\Apcon\AssetTab;

if (!defined('PLUGIN_APCON_DIR')) {
    define('PLUGIN_APCON_DIR', Plugin::getPhpDir('apcon'));
    define('PLUGIN_APCON_WEBDIR', Plugin::getWebDir('apcon'));
}

function plugin_init_apcon()
{
    global $PLUGIN_HOOKS, $CFG_GLPI;

    $PLUGIN_HOOKS['csrf_compliant']['apcon'] = true;

    if (!Plugin::isPluginActive('apcon')) {
        return;
    }

    $PLUGIN_HOOKS[Hooks::ADD_CSS]['apcon'] = ['apcon.css'];

    // Table <-> class map (explicit getTable() overrides are also defined).
    $mappings = [
        'glpi_plugin_apcon_connectors' => Connector::class,
        'glpi_plugin_apcon_endpoints'  => Endpoint::class,
    ];
    foreach ($mappings as $table => $class) {
        $CFG_GLPI['glpiitemtypetables'][$table] = $class;
        $CFG_GLPI['glpitablesitemtype'][$class] = $table;
    }

    Plugin::registerClass(Connector::class);
    Plugin::registerClass(Endpoint::class);

    // Profile rights tab
    Plugin::registerClass(Profile::class, ['addtabon' => ['Profile']]);
    $PLUGIN_HOOKS[Hooks::CHANGE_PROFILE]['apcon'] = [Profile::class, 'initProfile'];

    // "APCON" tab on assets (and anything else configured on a connector).
    Plugin::registerClass(AssetTab::class, ['addtabon' => AssetTab::itemtypes()]);

    // Menu under Tools
    if (Session::haveRight('plugin_apcon_connector', READ)) {
        $PLUGIN_HOOKS['menu_toadd']['apcon'] = ['admin' => Menu::class];
    }
}

function plugin_version_apcon()
{
    return [
        'name'         => 'APCON',
        'version'      => PLUGIN_APCON_VERSION,
        'author'       => 'Marak123',
        'license'      => 'MIT',
        'homepage'     => 'https://github.com/Marak123',
        'requirements' => [
            'glpi' => ['min' => '11.0', 'max' => '12.0'],
            'php'  => ['min' => '8.2'],
        ],
    ];
}

function plugin_apcon_check_prerequisites()
{
    return true;
}
