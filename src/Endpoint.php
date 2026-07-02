<?php

namespace GlpiPlugin\Apcon;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Html;
use Session;

/**
 * Endpoint - one API call within a Connector: method + path (with {{vars}}),
 * optional body, JSON response mapping (path → label → optional GLPI field),
 * cache TTL, CRON toggle and notification rule.
 */
class Endpoint extends CommonDBTM
{
    public static $rightname = 'plugin_apcon_connector';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_apcon_endpoints';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Zapytanie', 'Zapytania', $nb, 'apcon');
    }

    public static function getIcon()
    {
        return 'ti ti-api';
    }

    public static function getFormURL($full = true)
    {
        return ($full ? PLUGIN_APCON_WEBDIR : '') . '/front/endpoint.form.php';
    }

    /** Decoded mapping rows: [['path','label','target','format'], ...]. */
    public function mappingRows(): array
    {
        $raw = (string)($this->fields['mapping'] ?? '');
        $m   = $raw !== '' ? json_decode($raw, true) : [];
        return is_array($m) ? $m : [];
    }

    // ---- Tab on Connector ----
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Connector) {
            $n = countElementsInTable(self::getTable(), ['plugin_apcon_connectors_id' => $item->getID()]);
            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $n);
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Connector) {
            self::showForConnector($item);
            return true;
        }
        return false;
    }

    public static function showForConnector(Connector $connector): void
    {
        global $DB;
        $cid = $connector->getID();

        echo "<div class='mb-2'><a class='btn btn-primary btn-sm' href='" . self::getFormURL() . "?plugin_apcon_connectors_id=" . $cid . "'>"
            . "<i class='ti ti-plus'></i> " . __('Dodaj zapytanie', 'apcon') . "</a></div>";

        $rows = $DB->request(['FROM' => self::getTable(), 'WHERE' => ['plugin_apcon_connectors_id' => $cid], 'ORDER' => 'sort_order']);
        if (count($rows) === 0) {
            echo "<div class='alert alert-info'>" . __('Brak zapytań. Dodaj pierwsze.', 'apcon') . "</div>";
            return;
        }
        echo "<table class='tab_cadre_fixehov'><tr><th>" . __('Nazwa', 'apcon') . "</th><th>" . __('Metoda', 'apcon')
            . "</th><th>" . __('Ścieżka', 'apcon') . "</th><th>CRON</th><th>" . __('Powiadom.', 'apcon') . "</th></tr>";
        foreach ($rows as $r) {
            echo "<tr>";
            echo "<td><a href='" . self::getFormURLWithID((int)$r['id']) . "'>" . htmlspecialchars((string)$r['name']) . "</a></td>";
            echo "<td>" . htmlspecialchars((string)$r['http_method']) . "</td>";
            echo "<td><code>" . htmlspecialchars((string)$r['path']) . "</code></td>";
            echo "<td>" . ((int)$r['cron_enabled'] ? "<i class='ti ti-check text-green'></i>" : "—") . "</td>";
            echo "<td>" . ((int)$r['notify_enabled'] ? "<i class='ti ti-bell text-orange'></i>" : "—") . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }

    public function showForm($ID, array $options = [])
    {
        if (isset($options['plugin_apcon_connectors_id'])) {
            $this->fields['plugin_apcon_connectors_id'] = (int)$options['plugin_apcon_connectors_id'];
        }
        $this->initForm($ID, $options);
        $this->showFormHeader($options);

        $cid = (int)($this->fields['plugin_apcon_connectors_id'] ?? 0);
        echo Html::hidden('plugin_apcon_connectors_id', ['value' => $cid]);

        echo "<tr class='tab_bg_1'><td>" . __('Nazwa', 'apcon') . "</td><td>";
        echo Html::input('name', ['value' => $this->fields['name'] ?? '']);
        echo "</td><td>" . __('Metoda', 'apcon') . "</td><td>";
        Dropdown::showFromArray('http_method', ['GET' => 'GET', 'POST' => 'POST', 'PUT' => 'PUT'], ['value' => $this->fields['http_method'] ?? 'GET']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Ścieżka (po bazowym URL)', 'apcon') . "</td><td colspan='3'>";
        echo "<input class='form-control' style='width:90%;font-family:monospace;' name='path' value='" . htmlspecialchars($this->fields['path'] ?? '') . "' placeholder='/warranty?serial={{serial}}'>";
        echo "<small class='text-secondary'>" . __('Zmienne: {{serial}} {{otherserial}} {{name}} {{model}} {{manufacturer}} {{uuid}} oraz dowolna kolumna sprzętu np. {{locations_id}}.', 'apcon') . "</small>";
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Treść (body, dla POST/PUT)', 'apcon') . "</td><td colspan='3'>";
        echo "<textarea class='form-control' rows='2' style='font-family:monospace;' name='body_template' placeholder='{\"serial\":\"{{serial}}\"}'>" . htmlspecialchars((string)($this->fields['body_template'] ?? '')) . "</textarea>";
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Format odpowiedzi', 'apcon') . "</td><td colspan='3'>";
        Dropdown::showFromArray('response_format', [
            'auto' => __('automatycznie (JSON lub XML)', 'apcon'),
            'json' => 'JSON',
            'xml'  => 'XML',
        ], ['value' => $this->fields['response_format'] ?? 'auto']);
        echo " <small class='text-secondary'>" . __('XML jest mapowany tą samą składnią ścieżek; atrybuty pod @attributes.', 'apcon') . "</small>";
        echo "</td></tr>";

        // Mapping rows
        echo "<tr class='tab_bg_2'><td colspan='4'><b>" . __('Mapowanie odpowiedzi (JSON / XML → pole)', 'apcon') . "</b> <small class='text-secondary'>"
            . __('ścieżka np. Warranty.0.End ; zapis do pola np. comment albo infocom:warranty_date ; format: tekst/data', 'apcon') . "</small></td></tr>";
        $maps = $this->mappingRows();
        $count = max(6, count($maps) + 2);
        echo "<tr class='tab_bg_1'><td colspan='4'><table style='width:100%;'><tr>"
            . "<th>" . __('Ścieżka JSON', 'apcon') . "</th><th>" . __('Etykieta', 'apcon') . "</th><th>" . __('Zapis do pola', 'apcon') . "</th><th>" . __('Format', 'apcon') . "</th></tr>";
        for ($i = 0; $i < $count; $i++) {
            $m = $maps[$i] ?? ['path' => '', 'label' => '', 'target' => '', 'format' => 'text'];
            echo "<tr>";
            echo "<td><input class='form-control' name='map_path[]' value='" . htmlspecialchars((string)($m['path'] ?? '')) . "'></td>";
            echo "<td><input class='form-control' name='map_label[]' value='" . htmlspecialchars((string)($m['label'] ?? '')) . "'></td>";
            echo "<td><input class='form-control' name='map_target[]' value='" . htmlspecialchars((string)($m['target'] ?? '')) . "' placeholder='—'></td>";
            echo "<td><select class='form-select' name='map_format[]'>";
            foreach (['text' => __('tekst', 'apcon'), 'date' => __('data', 'apcon'), 'datetime' => __('data+czas', 'apcon')] as $fv => $fl) {
                echo "<option value='$fv'" . (($m['format'] ?? 'text') === $fv ? ' selected' : '') . ">$fl</option>";
            }
            echo "</select></td></tr>";
        }
        echo "</table></td></tr>";

        // Cache + CRON + notify
        echo "<tr class='tab_bg_1'><td>" . __('Pamięć podręczna', 'apcon') . "</td><td>";
        Dropdown::showFromArray('cache_ttl', [
            '0' => __('zawsze świeże', 'apcon'), '3600' => '1 h', '21600' => '6 h',
            '86400' => '1 dzień', '604800' => '7 dni', '2592000' => '30 dni',
        ], ['value' => (string)($this->fields['cache_ttl'] ?? '86400')]);
        echo "</td><td>" . __('CRON (cykliczne odpytywanie)', 'apcon') . "</td><td>";
        Dropdown::showYesNo('cron_enabled', $this->fields['cron_enabled'] ?? 0);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Powiadomienia', 'apcon') . "</td><td>";
        Dropdown::showYesNo('notify_enabled', $this->fields['notify_enabled'] ?? 0);
        echo "</td><td>" . __('Reguła powiadomienia', 'apcon') . "</td><td>";
        Dropdown::showFromArray('notify_op', [
            'date_within' => __('data ≤ X dni do końca', 'apcon'),
            'error'       => __('błąd zapytania', 'apcon'),
            'always'      => __('po każdym pobraniu', 'apcon'),
        ], ['value' => $this->fields['notify_op'] ?? 'date_within']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Pole do sprawdzenia (etykieta)', 'apcon') . "</td><td>";
        echo Html::input('notify_field', ['value' => $this->fields['notify_field'] ?? '', 'placeholder' => 'Koniec gwarancji']);
        echo "</td><td>" . __('Wartość (np. dni)', 'apcon') . "</td><td>";
        echo Html::input('notify_value', ['value' => $this->fields['notify_value'] ?? '30']);
        echo "</td></tr>";

        $this->showFormButtons($options);
        return true;
    }

    public function prepareInputForAdd($input)
    {
        return $this->coerce($input);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->coerce($input);
    }

    private function coerce($input)
    {
        if (isset($input['map_path']) && is_array($input['map_path'])) {
            $rows = [];
            foreach ($input['map_path'] as $i => $path) {
                $path = trim((string)$path);
                if ($path === '') {
                    continue;
                }
                $rows[] = [
                    'path'   => $path,
                    'label'  => trim((string)($input['map_label'][$i] ?? '')),
                    'target' => trim((string)($input['map_target'][$i] ?? '')),
                    'format' => (string)($input['map_format'][$i] ?? 'text'),
                ];
            }
            $input['mapping'] = json_encode($rows, JSON_UNESCAPED_UNICODE);
        }
        unset($input['map_path'], $input['map_label'], $input['map_target'], $input['map_format']);

        foreach (['cache_ttl', 'cron_enabled', 'notify_enabled'] as $k) {
            if (isset($input[$k])) {
                $input[$k] = (int)$input[$k];
            }
        }
        $method = strtoupper((string)($input['http_method'] ?? 'GET'));
        if (!in_array($method, ['GET', 'POST', 'PUT'], true)) {
            $method = 'GET';
        }
        $input['http_method'] = $method;

        if (isset($input['response_format'])) {
            $fmt = strtolower((string)$input['response_format']);
            $input['response_format'] = in_array($fmt, ['auto', 'json', 'xml'], true) ? $fmt : 'auto';
        }
        return $input;
    }
}
