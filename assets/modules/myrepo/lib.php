<?php
/** MyRepo: classi e costanti, usate dal modulo (core.php) e dal plugin MyRepoSync e dallo snippet MyRepo */
if (!defined('MODX_BASE_PATH')) {
    die();
}
if (!defined('MYREPO_VERSION')) {
    define('MYREPO_VERSION', '1.2.2');
    define('MYREPO_GUID', 'myrepo4c81d2e7f09b35a6');
    require_once __DIR__ . '/classes/MyRepoHttp.php';
    require_once __DIR__ . '/classes/MyRepoGithub.php';
    require_once __DIR__ . '/classes/MyRepo.php';
    require_once __DIR__ . '/classes/MyRepoPanel.php';
    require_once __DIR__ . '/classes/MyRepoPage.php';
}
