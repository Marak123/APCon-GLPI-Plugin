<?php

/**
 * APCON - on-demand executor. The Pobierz/Wyślij buttons on the asset tab POST
 * here; we run the endpoint, flash a result message and go back to the asset.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Apcon\Connector;
use GlpiPlugin\Apcon\Endpoint;
use GlpiPlugin\Apcon\Runner;

Session::checkLoginUser();

if (!Session::haveRight('plugin_apcon_use', UPDATE)) {
    throw new AccessDeniedHttpException();
}

$epid     = (int)($_POST['endpoints_id'] ?? 0);
$itemtype = (string)($_POST['itemtype'] ?? '');
$itemsId  = (int)($_POST['items_id'] ?? 0);
$isSend   = isset($_POST['do_send']);

if ($epid <= 0 || $itemtype === '' || $itemsId <= 0 || !class_exists($itemtype)) {
    Session::addMessageAfterRedirect(__('Nieprawidłowe żądanie.', 'apcon'), false, ERROR);
    Html::back();
}

$endpoint = new Endpoint();
$connector = new Connector();
if (!$endpoint->getFromDB($epid) || !$connector->getFromDB((int)$endpoint->fields['plugin_apcon_connectors_id'])) {
    Session::addMessageAfterRedirect(__('Nie znaleziono zapytania lub konektora.', 'apcon'), false, ERROR);
    Html::back();
}

if ((int)$connector->fields['is_active'] !== 1) {
    Session::addMessageAfterRedirect(__('Konektor jest nieaktywny.', 'apcon'), false, WARNING);
    Html::back();
}

$result = Runner::run(
    $endpoint,
    $connector,
    $itemtype,
    $itemsId,
    (int)Session::getLoginUserID(),
    true,
    $isSend ? 'send' : 'fetch'
);

if ($result['ok']) {
    $n = count(array_filter($result['values'], static fn($v) => ($v['value'] ?? '') !== ''));
    Session::addMessageAfterRedirect(
        sprintf(__('%1$s: OK (HTTP %2$d), wartości: %3$d', 'apcon'), $endpoint->fields['name'], $result['status'], $n),
        false,
        INFO
    );
} else {
    Session::addMessageAfterRedirect(
        sprintf(__('%1$s: błąd — %2$s', 'apcon'), $endpoint->fields['name'], $result['error'] ?: ('HTTP ' . $result['status'])),
        false,
        ERROR
    );
}

Html::back();
