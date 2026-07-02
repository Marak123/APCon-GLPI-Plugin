<?php

namespace GlpiPlugin\Apcon;

use CommonGLPI;
use Session;

class Menu extends CommonGLPI
{
    public static $rightname = 'plugin_apcon_connector';

    public static function getMenuName()
    {
        return 'APCON';
    }

    public static function getIcon()
    {
        return 'ti ti-plug-connected';
    }

    public static function getTypeName($nb = 0)
    {
        return self::getMenuName();
    }

    public static function getSearchURL($full = true)
    {
        $dir = $full ? PLUGIN_APCON_WEBDIR : '';
        return "$dir/front/menu.php";
    }

    public static function getMenuContent()
    {
        $menu = [
            'title' => self::getMenuName(),
            'page'  => PLUGIN_APCON_WEBDIR . '/front/menu.php',
            'icon'  => self::getIcon(),
        ];

        if (Session::haveRight('plugin_apcon_connector', READ)) {
            $menu['options']['connector'] = [
                'title' => Connector::getTypeName(2),
                'page'  => Connector::getSearchURL(false),
                'icon'  => Connector::getIcon(),
                'links' => ['search' => Connector::getSearchURL(false)],
            ];
            if (Session::haveRight('plugin_apcon_connector', CREATE)) {
                $menu['options']['connector']['links']['add'] = Connector::getFormURL(false);
            }
            $menu['options']['alerts'] = [
                'title' => __('Alerty / log', 'apcon'),
                'page'  => PLUGIN_APCON_WEBDIR . '/front/menu.php?tab=alerts',
                'icon'  => 'ti ti-bell',
            ];
        }

        return $menu;
    }
}
