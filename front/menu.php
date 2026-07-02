<?php

/**
 * APCON - landing: list connectors, or the global alerts/log view (?tab=alerts).
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Apcon\Menu;
use GlpiPlugin\Apcon\Connector;
use GlpiPlugin\Apcon\Endpoint;
use GlpiPlugin\Apcon\Log;

Session::checkLoginUser();

if (!Session::haveRight('plugin_apcon_connector', READ)) {
    throw new AccessDeniedHttpException();
}

Html::header('APCON', PLUGIN_APCON_WEBDIR . '/front/menu.php', 'admin', Menu::class);

global $DB;
$tab       = (string)($_GET['tab'] ?? 'connectors');
$canManage = Session::haveRight('plugin_apcon_connector', CREATE);

echo "<div style='max-width:1100px;margin:16px auto;'>";

echo "<div class='d-flex justify-content-between align-items-center mb-3'>";
echo "<h2 class='m-0'><i class='ti ti-plug-connected'></i> APCON</h2>";
echo "<div class='btn-list'>";
echo "<a href='" . PLUGIN_APCON_WEBDIR . "/front/menu.php' class='btn btn-sm " . ($tab === 'connectors' ? 'btn-primary' : 'btn-outline-secondary') . "'><i class='ti ti-plug'></i> " . __('Konektory', 'apcon') . "</a>";
echo "<a href='" . PLUGIN_APCON_WEBDIR . "/front/menu.php?tab=alerts' class='btn btn-sm " . ($tab === 'alerts' ? 'btn-primary' : 'btn-outline-secondary') . "'><i class='ti ti-bell'></i> " . __('Alerty / log', 'apcon') . "</a>";
if ($canManage) {
    echo "<a href='" . Connector::getFormURL() . "' class='btn btn-sm btn-outline-primary'><i class='ti ti-plus'></i> " . __('Nowy konektor', 'apcon') . "</a>";
}
echo "</div></div>";

if ($tab === 'alerts') {
    echo "<p class='text-secondary'>" . __('Ostatnie zdarzenia i alerty ze wszystkich konektorów.', 'apcon') . "</p>";
    Log::showAll();
    echo "</div>";
    Html::footer();
    return;
}

// Connectors list
$connectors = $DB->request(['FROM' => Connector::getTable(), 'ORDER' => 'name']);
if (count($connectors) === 0) {
    echo "<div class='alert alert-info'>" . __('Brak konektorów.', 'apcon') . ' ';
    if ($canManage) {
        echo "<a href='" . Connector::getFormURL() . "'>" . __('Utwórz pierwszy', 'apcon') . "</a>.";
    }
    echo "</div>";
} else {
    echo "<div class='row'>";
    foreach ($connectors as $c) {
        $cid    = (int)$c['id'];
        $nEp    = countElementsInTable(Endpoint::getTable(), ['plugin_apcon_connectors_id' => $cid]);
        $active = (int)$c['is_active'] === 1;
        echo "<div class='col-md-6 col-lg-4 mb-3'>";
        echo "<div class='card h-100 apcon-card'>";
        echo "<div class='card-body'>";
        echo "<div class='d-flex align-items-center mb-2' style='gap:8px;'>";
        echo "<span style='font-size:1.6rem;line-height:1;'><i class='ti ti-plug-connected'></i></span>";
        echo "<a href='" . Connector::getFormURLWithID($cid) . "' style='font-weight:700;font-size:1.05rem;'>" . htmlspecialchars((string)$c['name']) . "</a>";
        echo $active ? " <span class='badge bg-green-lt'>" . __('aktywny', 'apcon') . "</span>" : " <span class='badge bg-secondary'>" . __('nieaktywny', 'apcon') . "</span>";
        echo "</div>";
        if (!empty($c['base_url'])) {
            echo "<div class='text-secondary small text-truncate'><i class='ti ti-link'></i> " . htmlspecialchars((string)$c['base_url']) . "</div>";
        }
        echo "<div class='mt-2'><span class='badge bg-blue-lt'><i class='ti ti-api'></i> " . sprintf(_n('%d zapytanie', '%d zapytań', $nEp, 'apcon'), $nEp) . "</span></div>";
        echo "</div>";
        echo "<div class='card-footer'>";
        echo "<a href='" . Connector::getFormURLWithID($cid) . "' class='btn btn-sm btn-outline-secondary'><i class='ti ti-settings'></i> " . __('Konfiguruj', 'apcon') . "</a>";
        echo "</div>";
        echo "</div></div>";
    }
    echo "</div>";
}

echo "</div>";
Html::footer();
