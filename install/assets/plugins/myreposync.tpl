//<?php
/**
 * MyRepoSync
 *
 * Keeps the MyRepo catalog up to date when an extras page is saved, published, unpublished or deleted
 *
 * @category    plugin
 * @version     1.0.0
 * @author      Nicola Lambathakis http://www.tattoocms.it/
 * @internal    @events OnDocFormSave,OnDocFormDelete,OnDocFormUnDelete,OnDocPublished,OnDocUnPublished
 * @internal    @modx_category Manager and Admin
 * @internal    @installset base
 * @lastupdate  25/12/2026
 * @documentation https://github.com/Nicola1971/MyRepo/
 * @reportissues https://github.com/Nicola1971/MyRepo/issues
 */

$myRepoLib = MODX_BASE_PATH . 'assets/modules/myrepo/lib.php';
if (is_file($myRepoLib)) {
    require_once $myRepoLib;
    if ($myRepo = MyRepo::fromModule($modx)) {
        $myRepoParams = $modx->event->params;
        $myRepo->onEvent($modx->event->name, (int)(isset($myRepoParams['id']) ? $myRepoParams['id'] : (isset($myRepoParams['docid']) ? $myRepoParams['docid'] : 0)));
    }
}
