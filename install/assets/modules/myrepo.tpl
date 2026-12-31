//<?php
/**
 * MyRepo
 *
 * JSON catalogs for MyExtras, from the extras pages of the site and their GitHub releases
 *
 * @category    module
 * @version     1.3.1
 * @author      Nicola Lambathakis http://www.tattoocms.it/
 * @icon        fa fa-inbox
 * @internal    @properties &catalog_file=Catalog file (path from site root);string;extraspackages.json &parents=Folders with the extras pages (resource ids, comma separated, empty: whole site);string; &only_menu=Only pages shown in menu;list;yes,no;yes &exclude=Pages or folders to exclude (resource ids, comma separated);string; &hide_archived=Exclude repositories archived on GitHub;list;yes,no;no &github_token=GitHub token (optional, read-only);string; &tv_github=TV: GitHub repository;string;ExtrasGithub-URL &tv_version=TV: version (updated from GitHub);string;ExtrasVersion &tv_date=TV: release date (updated from GitHub);string;ExtrasReleaseDate &tv_file=TV: download link (updated from GitHub);string;ExtrasDownloadLink &tv_type=TV: element type;string;ExtrasType &tv_category=TV: category;string;ExtrasCategory &tv_image=TV: image;string;Thumbnail &tv_favorite=TV: favorite;string;ExtrasFavorite &tv_featured=TV: featured;string;ExtrasFeatured &tv_name=TV: element name in the manager (optional);string; &tv_hidden=TV: hidden (on the site but not in the catalog);string;ExtrasHidden &tv_downloads=TV: starting downloads, added to those of GitHub (optional);string;ExtrasDownloads &author=Default author;string; &images=Images in the catalog (all: page then manifest, page: page only, none: default image of the type);list;all,page,none;all &homepage=Extra link in MyExtras;list;repository,page;repository &max_versions=Versions per extra;string;10 &downloads=Show downloads (no, panel: column in the panel, all: also in pages and catalog. GitHub counts only ZIP files attached to releases);list;no,panel,all;no &downloads_detail=Show starting downloads + GitHub under the total in the panel;list;yes,no;no &ssl_verify=Verify SSL certificates;list;yes,no;yes
 * @internal    @guid myrepo4c81d2e7f09b35a6
 * @internal    @shareparams 0
 * @internal    @modx_category Manager and Admin
 * @internal    @installset base
 * @lastupdate  31/12/2026
 * @documentation https://github.com/Nicola1971/MyRepo/
 * @reportissues https://github.com/Nicola1971/MyRepo/issues
 */

include_once(MODX_BASE_PATH . 'assets/modules/myrepo/core.php');
