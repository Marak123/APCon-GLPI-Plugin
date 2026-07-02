<?php

namespace GlpiPlugin\Apcon;

use CommonGLPI;
use DbUtils;
use Html;
use ProfileRight;
use Session;

class Profile extends \Profile
{
    public static $rightname = 'profile';

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof \Profile && $item->getField('interface') === 'central') {
            return self::createTabEntry('APCON', 0, $item->getType(), 'ti ti-plug-connected');
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof \Profile) {
            $prof = new self();
            self::addDefaultProfileInfos($item->getID(), array_fill_keys(array_column(self::getAllRights(), 'field'), 0));
            $prof->showForm($item->getID());
        }
        return true;
    }

    public function showForm($profiles_id = 0, $openform = true, $closeform = true)
    {
        echo "<div class='firstbloc'>";
        $canedit = Session::haveRightsOr('profile', [CREATE, UPDATE, PURGE]);
        if ($canedit && $openform) {
            echo "<form method='post' action='" . (new \Profile())->getFormURL() . "'>";
        }
        $profile = new \Profile();
        $profile->getFromDB($profiles_id);
        $profile->displayRightsChoiceMatrix(self::getAllRights(), [
            'canedit'       => $canedit,
            'default_class' => 'tab_bg_2',
            'title'         => 'APCON',
        ]);
        if ($canedit && $closeform) {
            echo "<div class='center'>";
            echo Html::hidden('id', ['value' => $profiles_id]);
            echo Html::submit(_sx('button', 'Save'), ['name' => 'update', 'class' => 'btn btn-primary']);
            echo "</div>";
            Html::closeForm();
        }
        echo "</div>";
        return true;
    }

    public static function getAllRights($all = false)
    {
        return [
            [
                'itemtype' => Connector::class,
                'label'    => __('Konektory i zapytania (konfiguracja)', 'apcon'),
                'field'    => 'plugin_apcon_connector',
                'rights'   => [
                    READ   => __('Odczyt'),
                    CREATE => __('Tworzenie'),
                    UPDATE => __('Aktualizacja'),
                    DELETE => __('Usuwanie'),
                    PURGE  => __('Czyszczenie'),
                ],
            ],
            [
                'itemtype' => Connector::class,
                'label'    => __('Uruchamianie (pobierz / wyślij na sprzęcie)', 'apcon'),
                'field'    => 'plugin_apcon_use',
                'rights'   => [
                    READ   => __('Odczyt wyników'),
                    UPDATE => __('Wykonywanie'),
                ],
            ],
        ];
    }

    public static function createFirstAccess($profiles_id = null)
    {
        if ($profiles_id === null) {
            $profiles_id = $_SESSION['glpiactiveprofile']['id'] ?? 0;
        }
        if ((int)$profiles_id === 0) {
            return;
        }
        $values = [];
        foreach (self::getAllRights() as $right) {
            $max = 0;
            foreach (array_keys($right['rights']) as $value) {
                $max |= $value;
            }
            $values[$right['field']] = $max;
        }
        self::addDefaultProfileInfos($profiles_id, $values, true);
    }

    public static function initProfile()
    {
        global $DB;
        $dbu = new DbUtils();
        foreach (self::getAllRights() as $data) {
            if ($dbu->countElementsInTable('glpi_profilerights', ['name' => $data['field']]) == 0) {
                ProfileRight::addProfileRights([$data['field']]);
            }
        }
        if (isset($_SESSION['glpiactiveprofile']['id'])) {
            $it = $DB->request([
                'FROM'  => 'glpi_profilerights',
                'WHERE' => ['profiles_id' => $_SESSION['glpiactiveprofile']['id'], 'name' => ['LIKE', '%plugin_apcon%']],
            ]);
            foreach ($it as $prof) {
                $_SESSION['glpiactiveprofile'][$prof['name']] = $prof['rights'];
            }
        }
    }

    public static function addDefaultProfileInfos($profiles_id, $rights, $drop_existing = false)
    {
        $dbu          = new DbUtils();
        $profileRight = new ProfileRight();
        foreach ($rights as $right => $value) {
            $exists = $dbu->countElementsInTable('glpi_profilerights', ['profiles_id' => $profiles_id, 'name' => $right]);
            if ($exists && $drop_existing) {
                $profileRight->deleteByCriteria(['profiles_id' => $profiles_id, 'name' => $right]);
                $exists = 0;
            }
            if (!$exists) {
                $profileRight->add(['profiles_id' => $profiles_id, 'name' => $right, 'rights' => $value]);
                $_SESSION['glpiactiveprofile'][$right] = $value;
            }
        }
    }
}
