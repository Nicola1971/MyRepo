<?php if (!defined('IN_MANAGER_MODE')) die(); ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>MyRepo</title>
    <link rel="stylesheet" href="media/style/<?= $theme ?>/style.css">
    <link rel="stylesheet" href="<?= $h($base) ?>css/style.css?v=<?= $h($v('css/style.css')) ?>">
</head>
<body class="myrepo <?= $h($this->theme()) ?>" data-boot="<?= $h(json_encode($boot, JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
<h1><i class="fa fa-book"></i> MyRepo <small><?= $h(MYREPO_VERSION) ?></small></h1>
<div class="mr-main">
    <div class="mr-bar">
        <button type="button" class="btn btn-success" id="mrUpdate"><i class="fa fa-refresh"></i> <?= $h($L['update']) ?></button>
        <button type="button" class="btn btn-secondary" id="mrBuild" title="<?= $h($L['build_hint']) ?>"><i class="fa fa-file-code-o"></i> <?= $h($L['build']) ?></button>
        <input type="search" class="form-control" id="mrSearch" placeholder="<?= $h($L['search']) ?>" aria-label="<?= $h($L['search']) ?>">
        <label><input type="checkbox" id="mrOnly"> <?= $h($L['only_problems']) ?></label>
        <label id="mrFilteredBox" hidden><input type="checkbox" id="mrFiltered"> <span></span></label>
    </div>
    <p class="mr-catalog" id="mrCatalog"></p>
    <div id="mrMessages" aria-live="polite"></div>
    <div class="mr-scroll">
        <table class="table data mr-table">
            <thead><tr>
                <th><?= $h($L['extra']) ?></th><th><?= $h($L['type']) ?></th><th><?= $h($L['source']) ?></th>
                <th><?= $h($L['version']) ?></th><th><?= $h($L['date']) ?></th><th><?= $h($L['problems']) ?></th><th></th>
            </tr></thead>
            <tbody id="mrRows"></tbody>
        </table>
    </div>
</div>
<script src="<?= $h($base) ?>js/myrepo.js?v=<?= $h($v('js/myrepo.js')) ?>"></script>
</body>
</html>
