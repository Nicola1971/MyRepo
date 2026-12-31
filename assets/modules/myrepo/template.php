<?php if (!defined('IN_MANAGER_MODE')) die(); ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>MyRepo</title>
    <link rel="stylesheet" href="media/style/<?= $theme ?>/style.css">
    <link rel="stylesheet" href="<?= $h($base) ?>css/style.css?v=<?= $h($v('css/style.css')) ?>">
    <?= $head ?>

</head>
<body class="myrepo <?= $h($this->theme()) ?>" data-boot="<?= $h(json_encode($boot, JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
<h1 class="mr-title"><i class="fa fa-inbox" aria-hidden="true"></i> MyRepo <span class="mr-ver"><?= $h(MYREPO_VERSION) ?></span></h1>
<div class="mr-main">
    <div class="mr-bar">
        <button type="button" class="btn btn-success" id="mrUpdate"><i class="fa fa-refresh" aria-hidden="true"></i> <?= $h($L['update']) ?></button>
        <button type="button" class="btn btn-secondary" id="mrBuild" title="<?= $h($L['build_hint']) ?>"><i class="fa fa-file-code-o" aria-hidden="true"></i> <?= $h($L['build']) ?></button>
        <button type="button" class="btn btn-secondary" id="mrExport" aria-expanded="false" aria-controls="mrExportBox"><i class="fa fa-download" aria-hidden="true"></i> <?= $h($L['export']) ?></button>
        <input type="search" class="form-control" id="mrSearch" placeholder="<?= $h($L['search']) ?>" aria-label="<?= $h($L['search']) ?>">
        <select class="form-control" id="mrType" aria-label="<?= $h($L['type']) ?>" hidden></select>
    </div>
    <div class="mr-export" id="mrExportBox" hidden>
        <div class="mr-export-head"><strong id="mrExportCount"></strong> <span class="mr-note"><?= $h($L['export_hint']) ?></span></div>
        <div class="mr-cols">
            <?php foreach (array('title' => 'extra', 'type' => 'type', 'category' => 'category', 'version' => 'version', 'date' => 'date', 'description' => 'description',
                'repo' => 'source', 'url' => 'page', 'file' => 'file', 'file_url' => 'file_url') + ($this->repo->showDownloads() ? array('downloads' => 'l_downloads') : array())
                + array('problems' => 'problems') as $col => $label) { ?>
            <label><input type="checkbox" value="<?= $col ?>"> <span><?= $h($L[$label]) ?></span></label>
            <?php } ?>
        </div>
        <div class="mr-export-foot">
            <select class="form-control" id="mrFormat" aria-label="<?= $h($L['format']) ?>">
                <option value="csv">CSV (,)</option>
                <option value="excel">CSV (;) Excel</option>
                <option value="md">Markdown</option>
                <option value="html">HTML</option>
                <option value="pdf">PDF</option>
            </select>
            <button type="button" class="btn btn-success" id="mrSave"><i class="fa fa-download" aria-hidden="true"></i> <?= $h($L['l_download']) ?></button>
            <button type="button" class="btn btn-secondary" id="mrCopyText"><i class="fa fa-copy" aria-hidden="true"></i> <span><?= $h($L['copy_text']) ?></span></button>
        </div>
    </div>
    <div class="mr-catalog" id="mrCatalog" hidden>
        <i class="fa fa-link" aria-hidden="true"></i>
        <span class="mr-url" id="mrUrl"></span>
        <button type="button" class="mr-plain" id="mrCopy" title="<?= $h($L['copy']) ?>" aria-label="<?= $h($L['copy']) ?>"><i class="fa fa-copy" aria-hidden="true"></i></button>
        <span class="mr-note" id="mrDate"></span>
    </div>
    <div id="mrMessages" aria-live="polite"></div>
    <div class="mr-tabs">
        <?php foreach (array('catalog' => 't_catalog', 'favorites' => 't_favorites', 'featured' => 't_featured', 'problems' => 'problems', 'excluded' => 't_excluded', 'all' => 't_all') as $tab => $label) { ?>
        <button type="button" class="mr-tab" data-tab="<?= $tab ?>" aria-pressed="false"><?php if ($tab === 'favorites') { ?><i class="fa fa-star mr-fav" aria-hidden="true"></i> <?php } elseif ($tab === 'featured') { ?><i class="fa fa-certificate mr-feat" aria-hidden="true"></i> <?php } ?><?= $h($L[$label]) ?> <span class="mr-count">0</span></button>
        <?php } ?>
    </div>
    <div class="mr-scroll">
        <table class="table data mr-table">
            <thead><tr>
                <?php foreach (array_merge(array('title' => 'extra', 'type' => 'type', 'repo' => 'source', 'version' => 'version', 'date' => 'date'),
                    $this->repo->showDownloads() ? array('downloads' => 'l_downloads') : array(), array('problems' => 'problems')) as $col => $label) { ?>
                <th data-col="<?= $col ?>"><button type="button" class="mr-sort"><?= $h($L[$label]) ?> <i class="fa fa-sort" aria-hidden="true"></i></button></th>
                <?php } ?>
                <th></th>
            </tr></thead>
            <tbody id="mrRows"></tbody>
        </table>
    </div>
</div>
<script src="<?= $h($base) ?>js/myrepo.js?v=<?= $h($v('js/myrepo.js')) ?>"></script>
</body>
</html>
