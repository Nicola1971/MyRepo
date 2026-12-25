<?php
/** MyRepo: punto d'ingresso del modulo ($params arriva da evalModule()) */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true || !$modx->hasPermission('exec_module')) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}
require_once __DIR__ . '/lib.php';
$myRepoPanel = new MyRepoPanel($modx, new MyRepo($modx, isset($params) && is_array($params) ? $params : array()));
$myRepoPanel->handle(isset($_REQUEST['action']) ? (string)$_REQUEST['action'] : '');
