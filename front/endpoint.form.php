<?php

/**
 * APCON - Endpoint create/edit/delete. Redirects back to its parent connector.
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Apcon\Menu;
use GlpiPlugin\Apcon\Connector;
use GlpiPlugin\Apcon\Endpoint;

Session::checkLoginUser();

if (!Session::haveRight('plugin_apcon_connector', READ)) {
    throw new AccessDeniedHttpException();
}

$endpoint = new Endpoint();
$self     = PLUGIN_APCON_WEBDIR . '/front/endpoint.form.php';

$cid = (int)($_POST['plugin_apcon_connectors_id'] ?? $_GET['plugin_apcon_connectors_id'] ?? 0);
if ($cid === 0 && isset($_POST['id']) && $endpoint->getFromDB((int)$_POST['id'])) {
    $cid = (int)$endpoint->fields['plugin_apcon_connectors_id'];
}
$back = $cid > 0 ? Connector::getFormURLWithID($cid) : Connector::getSearchURL();

if (isset($_POST['add'])) {
    $endpoint->check(-1, CREATE, $_POST);
    $endpoint->add($_POST);
    Html::redirect($back);
} elseif (isset($_POST['update'])) {
    $endpoint->check((int)$_POST['id'], UPDATE);
    $endpoint->update($_POST);
    Html::redirect($back);
} elseif (isset($_POST['delete'])) {
    $endpoint->check((int)$_POST['id'], DELETE);
    $endpoint->delete($_POST);
    Html::redirect($back);
} elseif (isset($_POST['purge'])) {
    $endpoint->check((int)$_POST['id'], PURGE);
    $endpoint->delete($_POST, 1);
    Html::redirect($back);
} else {
    if (!isset($_GET['id'])) {
        $_GET['id'] = '';
    }
    Html::header(Endpoint::getTypeName(2), $self, 'admin', Menu::class);
    $endpoint->display($_GET);
    Html::footer();
}
