<?php

/**
 * APCON - Connector create/edit/delete (custom page → breadcrumb under
 * Tools ▸ APCON).
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Apcon\Menu;
use GlpiPlugin\Apcon\Connector;

Session::checkLoginUser();

if (!Session::haveRight('plugin_apcon_connector', READ)) {
    throw new AccessDeniedHttpException();
}

$connector = new Connector();
$self      = PLUGIN_APCON_WEBDIR . '/front/connector.form.php';

if (isset($_POST['add'])) {
    $connector->check(-1, CREATE, $_POST);
    $newID = $connector->add($_POST);
    Html::redirect($newID ? Connector::getFormURLWithID($newID) : Connector::getSearchURL());
} elseif (isset($_POST['update'])) {
    $connector->check((int)$_POST['id'], UPDATE);
    $connector->update($_POST);
    Html::back();
} elseif (isset($_POST['delete'])) {
    $connector->check((int)$_POST['id'], DELETE);
    $connector->delete($_POST);
    Html::redirect(Connector::getSearchURL());
} elseif (isset($_POST['purge'])) {
    $connector->check((int)$_POST['id'], PURGE);
    $connector->delete($_POST, 1);
    Html::redirect(Connector::getSearchURL());
} else {
    if (!isset($_GET['id'])) {
        $_GET['id'] = '';
    }
    Html::header(Connector::getTypeName(2), $self, 'admin', Menu::class);
    $connector->display($_GET);
    Html::footer();
}
