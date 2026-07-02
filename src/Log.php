<?php

namespace GlpiPlugin\Apcon;

use CommonDBTM;
use CommonGLPI;
use Html;
use Session;

/**
 * Log - audit trail of API calls and notifications (action = fetch/send/cron/alert).
 * Shown as a tab on the Connector, on the asset tab, and in the menu "Alerty / log".
 */
class Log extends CommonDBTM
{
    public static $rightname = 'plugin_apcon_connector';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_apcon_logs';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Wpis dziennika', 'Dziennik API', $nb, 'apcon');
    }

    public static function getIcon()
    {
        return 'ti ti-history';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Connector) {
            return self::createTabEntry(__('Dziennik', 'apcon'), 0, $item->getType(), self::getIcon());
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

    /** Endpoint ids belonging to a connector. */
    private static function endpointIds(int $connectorId): array
    {
        global $DB;
        $ids = [];
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => Endpoint::getTable(), 'WHERE' => ['plugin_apcon_connectors_id' => $connectorId]]) as $r) {
            $ids[] = (int)$r['id'];
        }
        return $ids;
    }

    public static function showForConnector(Connector $connector): void
    {
        global $DB;
        $eids = self::endpointIds($connector->getID());
        if (empty($eids)) {
            echo "<div class='alert alert-info'>" . __('Brak wpisów.', 'apcon') . "</div>";
            return;
        }
        $rows = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['plugin_apcon_endpoints_id' => $eids],
            'ORDER' => 'date_creation DESC',
            'LIMIT' => 200,
        ]);
        self::renderTable($rows, true);
    }

    /** Recent logs/alerts for one asset (used on the asset tab). */
    public static function showForItem(string $itemtype, int $itemsId, int $limit = 30): void
    {
        global $DB;
        $rows = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['itemtype' => $itemtype, 'items_id' => $itemsId],
            'ORDER' => 'date_creation DESC',
            'LIMIT' => $limit,
        ]);
        if (count($rows) === 0) {
            return;
        }
        echo "<h4 class='mt-3'>" . __('Ostatnie zdarzenia', 'apcon') . "</h4>";
        self::renderTable($rows, false);
    }

    /** Global alerts/log view for the menu. */
    public static function showAll(string $onlyAction = ''): void
    {
        global $DB;
        $where = [];
        if ($onlyAction !== '') {
            $where['action'] = $onlyAction;
        }
        $rows = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => $where,
            'ORDER' => 'date_creation DESC',
            'LIMIT' => 300,
        ]);
        if (count($rows) === 0) {
            echo "<div class='alert alert-info'>" . __('Brak zdarzeń.', 'apcon') . "</div>";
            return;
        }
        self::renderTable($rows, true);
    }

    private static function renderTable(iterable $rows, bool $withTarget): void
    {
        echo "<div class='table-responsive'><table class='tab_cadre_fixehov apcon-log'>";
        echo "<tr><th>" . __('Data', 'apcon') . "</th><th>" . __('Akcja', 'apcon') . "</th>";
        if ($withTarget) {
            echo "<th>" . __('Sprzęt', 'apcon') . "</th>";
        }
        echo "<th>" . __('Zapytanie', 'apcon') . "</th><th>" . __('Status', 'apcon') . "</th><th>" . __('Wiadomość', 'apcon') . "</th></tr>";

        foreach ($rows as $r) {
            echo "<tr>";
            echo "<td style='white-space:nowrap;'>" . Html::convDateTime($r['date_creation']) . "</td>";
            echo "<td>" . self::actionBadge((string)$r['action'], (string)$r['level']) . "</td>";
            if ($withTarget) {
                echo "<td>" . self::itemLink((string)$r['itemtype'], (int)$r['items_id']) . "</td>";
            }
            echo "<td>" . self::endpointName((int)$r['plugin_apcon_endpoints_id']) . "</td>";
            $statusTxt = (int)$r['http_status'] ? (string)$r['http_status'] : '—';
            $statusCls = (int)$r['is_ok'] ? 'text-green' : 'text-red';
            echo "<td class='$statusCls'>" . $statusTxt . "</td>";
            echo "<td>" . htmlspecialchars((string)$r['message']) . "</td>";
            echo "</tr>";
        }
        echo "</table></div>";
    }

    private static function actionBadge(string $action, string $level): string
    {
        $map = [
            'fetch' => ['ti-download', 'bg-blue-lt', __('pobranie', 'apcon')],
            'send'  => ['ti-upload', 'bg-purple-lt', __('wysłanie', 'apcon')],
            'cron'  => ['ti-clock', 'bg-secondary', 'CRON'],
            'alert' => ['ti-bell', 'bg-orange-lt', __('alert', 'apcon')],
        ];
        [$icon, $cls, $lbl] = $map[$action] ?? ['ti-point', 'bg-secondary', $action];
        if ($action === 'alert' && $level === 'error') {
            $cls = 'bg-red-lt';
        }
        return "<span class='badge $cls'><i class='ti $icon'></i> " . htmlspecialchars($lbl) . "</span>";
    }

    private static function endpointName(int $id): string
    {
        if ($id <= 0) {
            return '—';
        }
        $ep = new Endpoint();
        if ($ep->getFromDB($id)) {
            return "<a href='" . Endpoint::getFormURLWithID($id) . "'>" . htmlspecialchars((string)$ep->fields['name']) . "</a>";
        }
        return '#' . $id;
    }

    private static function itemLink(string $itemtype, int $itemsId): string
    {
        if ($itemtype === '' || !class_exists($itemtype)) {
            return '—';
        }
        $obj = new $itemtype();
        if ($obj->getFromDB($itemsId)) {
            $label = htmlspecialchars((string)($obj->fields['name'] ?? ('#' . $itemsId)));
            $url   = method_exists($itemtype, 'getFormURLWithID') ? $itemtype::getFormURLWithID($itemsId) : '';
            return $url ? "<a href='$url'>$label</a>" : $label;
        }
        return $itemtype::getTypeName(1) . ' #' . $itemsId;
    }
}
