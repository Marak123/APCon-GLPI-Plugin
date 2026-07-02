<?php

namespace GlpiPlugin\Apcon;

use CommonDBTM;
use CommonGLPI;
use Html;
use Session;

/**
 * AssetTab - the "APCON" tab shown on assets: per-endpoint on-demand buttons
 * (Pobierz / Wyślij), the last fetched values, and recent events/alerts.
 */
class AssetTab extends CommonGLPI
{
    public static $rightname = 'plugin_apcon_use';

    /** Item types the tab is registered on (assets + custom assets). */
    public static function itemtypes(): array
    {
        try {
            return array_keys(Connector::itemtypeChoices());
        } catch (\Throwable $e) {
            return ['Computer', 'Monitor', 'Phone', 'Printer', 'Peripheral', 'NetworkEquipment'];
        }
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof CommonDBTM)) {
            return '';
        }
        if (!Session::haveRightsOr('plugin_apcon_use', [READ, UPDATE]) && !Session::haveRight('plugin_apcon_connector', READ)) {
            return '';
        }
        if (!self::hasConnectorFor($item->getType())) {
            return '';
        }
        return self::createTabEntry('APCON', 0, $item->getType(), 'ti ti-plug-connected');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof CommonDBTM) {
            self::showForItem($item);
            return true;
        }
        return false;
    }

    private static function hasConnectorFor(string $itemtype): bool
    {
        return !empty(self::connectorsFor($itemtype));
    }

    /** @return Connector[] active connectors applicable to $itemtype. */
    private static function connectorsFor(string $itemtype): array
    {
        global $DB;
        $out = [];
        if (!$DB->tableExists(Connector::getTable())) {
            return $out;
        }
        foreach ($DB->request(['FROM' => Connector::getTable(), 'WHERE' => ['is_active' => 1], 'ORDER' => 'name']) as $row) {
            $c = new Connector();
            $c->getFromResultSet($row);
            if (in_array($itemtype, $c->itemtypesList(), true)) {
                $out[] = $c;
            }
        }
        return $out;
    }

    public static function showForItem(CommonDBTM $item): void
    {
        global $DB;
        $itemtype = $item->getType();
        $itemsId  = $item->getID();
        $canRun   = Session::haveRight('plugin_apcon_use', UPDATE);

        $connectors = self::connectorsFor($itemtype);
        if (empty($connectors)) {
            echo "<div class='alert alert-info'>" . __('Brak konektorów dla tego typu sprzętu.', 'apcon') . "</div>";
            return;
        }

        $csrf = Session::getNewCSRFToken();
        $action = PLUGIN_APCON_WEBDIR . '/front/action.php';

        foreach ($connectors as $conn) {
            $cid = $conn->getID();
            echo "<div class='card mb-3 apcon-card'>";
            echo "<div class='card-header d-flex align-items-center' style='gap:8px;'>";
            echo "<i class='ti ti-plug-connected'></i> <b>" . htmlspecialchars((string)$conn->fields['name']) . "</b>";
            if (!(int)$conn->fields['is_active']) {
                echo " <span class='badge bg-secondary'>" . __('nieaktywny', 'apcon') . "</span>";
            }
            echo "</div><div class='card-body'>";

            $eps = $DB->request(['FROM' => Endpoint::getTable(), 'WHERE' => ['plugin_apcon_connectors_id' => $cid], 'ORDER' => 'sort_order']);
            if (count($eps) === 0) {
                echo "<div class='text-secondary'>" . __('Brak zapytań w tym konektorze.', 'apcon') . "</div>";
            }

            foreach ($eps as $er) {
                $epid   = (int)$er['id'];
                $method = strtoupper((string)$er['http_method']);
                // "Send" only when the endpoint maps nothing back; a POST that
                // returns data (e.g. Lenovo warranty) is a "Pobierz".
                $mapRaw = trim((string)($er['mapping'] ?? ''));
                $isRead = $mapRaw !== '' && $mapRaw !== '[]';
                $isSend = !$isRead;

                echo "<div class='apcon-endpoint border-top py-2'>";
                echo "<div class='d-flex align-items-center justify-content-between' style='gap:12px;'>";
                echo "<div><b>" . htmlspecialchars((string)$er['name']) . "</b> <span class='badge bg-blue-lt'>" . $method . "</span></div>";

                if ($canRun) {
                    $btnLbl  = $isSend ? __('Wyślij', 'apcon') : __('Pobierz', 'apcon');
                    $btnIcon = $isSend ? 'ti-upload' : 'ti-download';
                    $btnName = $isSend ? 'do_send' : 'do_fetch';
                    echo "<form method='post' action='" . $action . "' style='margin:0;'>";
                    echo Html::hidden('_glpi_csrf_token', ['value' => $csrf]);
                    echo Html::hidden('endpoints_id', ['value' => $epid]);
                    echo Html::hidden('itemtype', ['value' => $itemtype]);
                    echo Html::hidden('items_id', ['value' => $itemsId]);
                    echo "<button class='btn btn-sm btn-outline-primary' name='" . $btnName . "' value='1'><i class='ti " . $btnIcon . "'></i> " . $btnLbl . "</button>";
                    echo "</form>";
                }
                echo "</div>";

                self::renderCached($epid, $itemtype, $itemsId);
                echo "</div>";
            }

            echo "</div></div>";
        }

        Log::showForItem($itemtype, $itemsId);
    }

    private static function renderCached(int $endpointId, string $itemtype, int $itemsId): void
    {
        global $DB;
        $row = $DB->request(['FROM' => 'glpi_plugin_apcon_results', 'WHERE' => [
            'plugin_apcon_endpoints_id' => $endpointId, 'itemtype' => $itemtype, 'items_id' => $itemsId,
        ]])->current();

        if (!$row) {
            echo "<div class='text-secondary small mt-1'>" . __('Brak pobranych danych.', 'apcon') . "</div>";
            return;
        }
        $values = json_decode((string)($row['payload'] ?? '[]'), true) ?: [];
        if (empty($values)) {
            echo "<div class='text-secondary small mt-1'>" . __('Brak zmapowanych wartości.', 'apcon') . "</div>";
        } else {
            echo "<table class='table table-sm apcon-values mt-1 mb-1'>";
            foreach ($values as $v) {
                echo "<tr><td class='text-secondary' style='width:40%;'>" . htmlspecialchars((string)($v['label'] ?? '')) . "</td>";
                echo "<td><b>" . htmlspecialchars((string)($v['value'] ?? '')) . "</b>";
                if (!empty($v['target'])) {
                    echo " <span class='badge bg-green-lt' title='" . __('zapisano do pola', 'apcon') . "'><i class='ti ti-arrow-right'></i> " . htmlspecialchars((string)$v['target']) . "</span>";
                }
                echo "</td></tr>";
            }
            echo "</table>";
        }
        if (!empty($row['fetched_at'])) {
            echo "<div class='text-secondary small'>" . __('Pobrano:', 'apcon') . ' ' . Html::convDateTime((string)$row['fetched_at']) . "</div>";
        }
    }
}
