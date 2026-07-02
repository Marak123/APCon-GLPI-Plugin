<?php

namespace GlpiPlugin\Apcon;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Html;
use Session;

/**
 * Connector - one external API integration: base URL, auth, and which asset
 * types it applies to. Has Endpoints (the actual calls). Also the CRON entry.
 */
class Connector extends CommonDBTM
{
    public static $rightname = 'plugin_apcon_connector';
    public $dohistory = true;

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_apcon_connectors';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Konektor', 'Konektory', $nb, 'apcon');
    }

    public static function getIcon()
    {
        return 'ti ti-plug-connected';
    }

    public static function getFormURL($full = true)
    {
        return ($full ? PLUGIN_APCON_WEBDIR : '') . '/front/connector.form.php';
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(Endpoint::class, $ong, $options);
        $this->addStandardTab(Log::class, $ong, $options);
        return $ong;
    }

    /** Item types selectable for a connector (assets + custom assets). */
    public static function itemtypeChoices(): array
    {
        global $CFG_GLPI, $DB;
        $list = [];
        $core = ['Computer', 'Monitor', 'Phone', 'Printer', 'Peripheral', 'NetworkEquipment'];
        foreach ($core as $it) {
            if (class_exists($it)) {
                $list[$it] = $it::getTypeName(1);
            }
        }
        foreach (($CFG_GLPI['linkuser_types'] ?? []) as $it) {
            if (is_string($it) && class_exists($it) && !isset($list[$it])) {
                $list[$it] = $it::getTypeName(1);
            }
        }
        if (isset($DB) && $DB->tableExists('glpi_assets_assetdefinitions')) {
            foreach ($DB->request(['FROM' => 'glpi_assets_assetdefinitions']) as $def) {
                $cls = 'Glpi\\CustomAsset\\' . ($def['system_name'] ?? '') . 'Asset';
                if (class_exists($cls) && !isset($list[$cls])) {
                    $list[$cls] = $cls::getTypeName(1);
                }
            }
        }
        asort($list);
        return $list;
    }

    /** @return string[] item types this connector applies to. */
    public function itemtypesList(): array
    {
        $raw  = (string)($this->fields['itemtypes'] ?? '');
        $list = $raw !== '' ? json_decode($raw, true) : [];
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        echo "<tr class='tab_bg_1'><td>" . __('Nazwa', 'apcon') . "</td><td>";
        echo Html::input('name', ['value' => $this->fields['name'] ?? '']);
        echo "</td><td>" . __('Aktywny', 'apcon') . "</td><td>";
        Dropdown::showYesNo('is_active', $this->fields['is_active'] ?? 1);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Bazowy URL', 'apcon') . "</td><td colspan='3'>";
        echo "<input type='url' class='form-control' name='base_url' style='width:90%' value='" . htmlspecialchars($this->fields['base_url'] ?? '') . "' placeholder='https://api.example.com'>";
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Typy sprzętu', 'apcon') . "</td><td colspan='3'>";
        $sel = $this->itemtypesList();
        echo "<select class='form-select' name='itemtypes[]' multiple size='4' style='min-width:280px;'>";
        foreach (self::itemtypeChoices() as $val => $lbl) {
            echo "<option value='" . htmlspecialchars((string)$val) . "'" . (in_array($val, $sel, true) ? ' selected' : '') . ">" . htmlspecialchars((string)$lbl) . "</option>";
        }
        echo "</select> <small class='text-secondary'>" . __('Ctrl = kilka', 'apcon') . "</small>";
        echo "</td></tr>";

        // --- Auth ---
        $at = $this->fields['auth_type'] ?? 'none';
        echo "<tr class='tab_bg_1'><td>" . __('Uwierzytelnianie', 'apcon') . "</td><td>";
        Dropdown::showFromArray('auth_type', [
            'none'   => __('Brak', 'apcon'),
            'apikey' => __('Klucz API (nagłówek)', 'apcon'),
            'bearer' => __('Token Bearer', 'apcon'),
            'basic'  => __('Basic (login + hasło)', 'apcon'),
        ], ['value' => $at]);
        echo "</td><td>" . __('Nazwa nagłówka (dla Klucz API)', 'apcon') . "</td><td>";
        echo Html::input('auth_param', ['value' => $this->fields['auth_param'] ?? '', 'placeholder' => 'X-API-Key / ClientID']);
        echo "</td></tr>";

        $hasSecret = !empty($this->fields['auth_secret']);
        $hasPass   = !empty($this->fields['auth_pass']);
        echo "<tr class='tab_bg_1'><td>" . __('Klucz / token', 'apcon') . "</td><td>";
        echo "<input type='password' class='form-control' name='auth_secret' autocomplete='new-password' placeholder='" . ($hasSecret ? __('(zapisane — wpisz, aby zmienić)', 'apcon') : '') . "'>";
        echo "</td><td>" . __('Login (Basic)', 'apcon') . "</td><td>";
        echo Html::input('auth_user', ['value' => $this->fields['auth_user'] ?? '']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Hasło (Basic)', 'apcon') . "</td><td>";
        echo "<input type='password' class='form-control' name='auth_pass' autocomplete='new-password' placeholder='" . ($hasPass ? __('(zapisane — wpisz, aby zmienić)', 'apcon') : '') . "'>";
        echo "</td><td>" . __('E-mail do powiadomień', 'apcon') . "</td><td>";
        echo Html::input('notify_email', ['value' => $this->fields['notify_email'] ?? '', 'placeholder' => 'it@example.com']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Opis', 'apcon') . "</td><td colspan='3'>";
        echo Html::input('comment', ['value' => $this->fields['comment'] ?? '']);
        echo "</td></tr>";

        $this->showFormButtons($options);
        return true;
    }

    public function prepareInputForAdd($input)
    {
        return $this->coerce($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->coerce($input, false);
    }

    private function coerce(array $input, bool $isAdd): array
    {
        if (isset($input['is_active'])) {
            $input['is_active'] = (int)$input['is_active'];
        }
        if (isset($input['itemtypes']) && is_array($input['itemtypes'])) {
            $valid = array_keys(self::itemtypeChoices());
            $input['itemtypes'] = json_encode(array_values(array_intersect($valid, $input['itemtypes'])));
        }
        // Secrets: empty on update = keep existing; non-empty = (re)encrypt.
        foreach (['auth_secret' => 'auth_secret', 'auth_pass' => 'auth_pass'] as $field => $col) {
            if (array_key_exists($field, $input)) {
                if ($input[$field] === '' && !$isAdd) {
                    unset($input[$field]);
                } elseif ($input[$field] !== '') {
                    $input[$field] = Crypt::encrypt((string)$input[$field]);
                }
            }
        }
        return $input;
    }

    // ---- CRON ----
    public static function cronInfo($name)
    {
        return ['description' => __('APCON: cykliczne odpytywanie API i powiadomienia', 'apcon')];
    }

    public static function cronApconRefresh(\CronTask $task)
    {
        return Runner::runCron($task);
    }
}
