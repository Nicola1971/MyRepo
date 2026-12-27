//<?php
/**
 * MyRepo
 *
 * Changelog and GitHub box for the page of an extra, from the data saved by the MyRepo module
 *
 * @category    snippet
 * @version     1.0.3
 * @author      Nicola Lambathakis http://www.tattoocms.it/
 * @internal    @modx_category Manager and Admin
 * @internal    @installset base
 * @lastupdate  27/12/2026
 * @documentation https://github.com/Nicola1971/MyRepo/
 * @reportissues https://github.com/Nicola1971/MyRepo/issues
 */

// [[MyRepo? &show=`github`]]
// [[MyRepo? &show=`changelog` &limit=`1`]]
// &show (changelog, github), &limit (0: all), &open (yes, no: first version open), &lang (en, it, de, es, fr, nl, ru, uk), &id,
// &tpl, &outerTpl (chunk name, or @FILE:name.html; examples in assets/snippets/myrepo/tpl/)
$myRepoLib = MODX_BASE_PATH . 'assets/modules/myrepo/lib.php';
if (!is_file($myRepoLib)) {
    return '';
}
require_once $myRepoLib;
return MyRepoPage::snippet($modx, isset($modx->event->params) && is_array($modx->event->params) ? $modx->event->params : array());
