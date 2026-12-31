<?php
/**
 * MyRepo — il motore: trova gli extras tra le risorse del sito, legge le versioni da GitHub, aggiorna le TV e
 * scrive il catalogo JSON per MyExtras.
 */
class MyRepo
{
    private $modx;
    private $cfg;
    private $http;
    private $tvs = null;

    /** Campi del catalogo → parametro del modulo con il nome della TV */
    private static $fields = array('github', 'version', 'date', 'file', 'type', 'category', 'image', 'favorite', 'featured', 'name', 'hidden', 'downloads');

    public function __construct($modx, array $p)
    {
        $this->modx = $modx;
        $get = function ($key, $def = '') use ($p) {
            return isset($p[$key]) && is_scalar($p[$key]) ? trim((string)$p[$key]) : $def;
        };
        $this->cfg = array(
            'catalog'  => $get('catalog_file', 'extraspackages.json'),
            'parents'  => array_filter(array_map('intval', explode(',', $get('parents')))),
            // filtri
            'menu'     => strtolower($get('only_menu', 'yes')) !== 'no',
            'exclude'  => array_filter(array_map('intval', explode(',', $get('exclude')))),
            'archived' => strtolower($get('hide_archived', 'no')) === 'yes',
            'token'    => $get('github_token'),
            'author'   => $get('author'),
            'max'      => max(1, (int)$get('max_versions', '10')),
            'homepage' => $get('homepage', 'repository'),
            'images'   => strtolower($get('images', 'all')), // all, page, none
            // no, panel (colonna nel pannello), all (anche pagine e catalogo): il totale è parziale finché le release non hanno uno ZIP allegato
            'downloads' => in_array(strtolower($get('downloads', 'no')), array('panel', 'all'), true) ? strtolower($get('downloads')) : 'no',
            'downloads_detail' => strtolower($get('downloads_detail', 'no')) === 'yes',
            'ssl'      => strtolower($get('ssl_verify', 'yes')) !== 'no',
            'tv'       => array(),
        );
        foreach (self::$fields as $f) {
            $this->cfg['tv'][$f] = $get('tv_' . $f, isset(self::$optional[$f]) ? self::$optional[$f] : '');
        }
        $this->http = new MyRepoHttp($this->cfg['token'], $this->cfg['ssl']);
    }

    /** TV facoltative, riconosciute dal nome anche se il parametro manca (siti aggiornati) e senza avviso se la TV non c'è */
    private static $optional = array('hidden' => 'ExtrasHidden', 'downloads' => 'ExtrasDownloads');

    /** Istanza con la configurazione del modulo installato (per il plugin); null se il modulo non c'è o è disattivato */
    public static function fromModule($modx)
    {
        $row = $modx->db->getRow($modx->db->select('properties', $modx->getFullTableName('site_modules'),
            "guid='" . MYREPO_GUID . "' AND disabled=0", 'id DESC', 1));
        if (!$row) {
            return null;
        }
        $p = $modx->parseProperties($row['properties'], 'MyRepo', 'module');
        return new self($modx, is_array($p) ? $p : array());
    }

    /** Download di partenza scritti nella TV ("1.250" → 1250), da sommare a quelli di GitHub */
    private static function baseDownloads($value)
    {
        return (int)preg_replace('/\D+/', '', (string)$value);
    }

    /** Colonna dei download nel pannello */
    public function showDownloads()
    {
        return $this->cfg['downloads'] !== 'no';
    }

    public function hasToken()
    {
        return $this->cfg['token'] !== '';
    }

    // ------------------------------------------------------------------ TV

    /** TV configurate che esistono nel sito: campo → id, name, type, default_text */
    private function tvs()
    {
        if ($this->tvs !== null) {
            return $this->tvs;
        }
        $this->tvs = array();
        $names = array_filter($this->cfg['tv'], 'strlen');
        if ($names) {
            $in = array();
            foreach ($names as $n) {
                $in[] = "'" . $this->modx->db->escape($n) . "'";
            }
            $rs = $this->modx->db->select('id, name, type, default_text', $this->modx->getFullTableName('site_tmplvars'),
                'name IN (' . implode(',', $in) . ')');
            while ($r = $this->modx->db->getRow($rs)) {
                foreach ($names as $field => $n) {
                    if (strcasecmp($n, $r['name']) === 0) {
                        $this->tvs[$field] = $r;
                    }
                }
            }
        }
        return $this->tvs;
    }

    /** Nomi delle TV indicate nella configurazione ma assenti dal sito */
    public function missingTvs()
    {
        $out = array();
        foreach ($this->cfg['tv'] as $field => $name) {
            if ($name !== '' && !isset($this->tvs()[$field]) && !(isset(self::$optional[$field]) && self::$optional[$field] === $name)) {
                $out[] = $name;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ extras

    /**
     * Extras: risorse pubblicate e non protette, con la TV del repository o quella del download compilata,
     * dentro le cartelle configurate (se indicate). Quelli esclusi dai filtri sulle pagine (menu, id) ci sono solo con
     * $filtered: non vengono letti da GitHub e le loro TV non cambiano.
     * @return array id => riga di site_content + 'tv' (campo => valore), 'filter' (motivo dell'esclusione o '')
     */
    public function extras($onlyId = 0, $filtered = false)
    {
        $db = $this->modx->db;
        $tvs = $this->tvs();
        $key = array();
        foreach (array('github', 'file') as $f) {
            if (isset($tvs[$f])) {
                $key[] = (int)$tvs[$f]['id'];
            }
        }
        if (!$key) {
            return array();
        }
        $values = $this->modx->getFullTableName('site_tmplvar_contentvalues');
        $rs = $db->query('SELECT DISTINCT c.id, c.pagetitle, c.description, c.introtext, c.alias, c.parent, c.template, c.hidemenu FROM '
            . $this->modx->getFullTableName('site_content') . ' c INNER JOIN ' . $values . ' v ON v.contentid = c.id'
            . ' WHERE v.tmplvarid IN (' . implode(',', $key) . ") AND v.value <> ''"
            . ' AND c.published = 1 AND c.deleted = 0 AND c.privateweb = 0'
            . ($onlyId ? ' AND c.id = ' . (int)$onlyId : '') . ' ORDER BY c.pagetitle, c.id');
        $docs = array();
        while ($r = $db->getRow($rs)) {
            $docs[(int)$r['id']] = $r;
        }
        if ($docs && $this->cfg['parents']) {
            $tree = $this->tree($this->cfg['parents']);
            foreach ($docs as $id => $d) {
                if (!isset($tree[$id])) {
                    unset($docs[$id]);
                }
            }
        }
        $out = $docs && $this->cfg['exclude'] ? $this->tree($this->cfg['exclude']) + array_fill_keys($this->cfg['exclude'], true) : array();
        foreach ($docs as $id => $d) {
            $docs[$id]['filter'] = isset($out[$id]) ? 'f_id' : ($this->cfg['menu'] && !empty($d['hidemenu']) ? 'f_menu' : '');
            if ($docs[$id]['filter'] !== '' && !$filtered) {
                unset($docs[$id]);
            }
        }
        if (!$docs) {
            return array();
        }

        $byId = array();
        foreach ($tvs as $field => $tv) {
            $byId[(int)$tv['id']][] = $field;
            $def = trim((string)$tv['default_text']);
            foreach ($docs as $id => $d) {
                $docs[$id]['tv'][$field] = $def !== '' && $def[0] !== '@' ? $def : '';
            }
        }
        $rs = $db->select('tmplvarid, contentid, value', $values, 'contentid IN (' . implode(',', array_keys($docs))
            . ') AND tmplvarid IN (' . implode(',', array_keys($byId)) . ')');
        while ($r = $db->getRow($rs)) {
            foreach ($byId[(int)$r['tmplvarid']] as $field) {
                $docs[(int)$r['contentid']]['tv'][$field] = trim((string)$r['value']);
            }
        }
        foreach ($docs as $id => $d) {
            $file = isset($d['tv']['file']) ? $d['tv']['file'] : '';
            $docs[$id]['repo'] = MyRepoGithub::repo(isset($d['tv']['github']) ? $d['tv']['github'] : '');
            // una TV di tipo URL lasciata vuota può contenere solo "https://"
            if ($docs[$id]['repo'] === '' && trim(isset($d['tv']['github']) ? $d['tv']['github'] : '') === ''
                && preg_replace('~^https?://$~i', '', $file) === '') {
                unset($docs[$id]);
            }
        }
        return $docs;
    }

    /** Discendenti di una o più risorse (id => true) */
    private function tree(array $level)
    {
        $out = array();
        while ($level) {
            $rs = $this->modx->db->select('id', $this->modx->getFullTableName('site_content'),
                'parent IN (' . implode(',', array_map('intval', $level)) . ')');
            $level = array();
            while ($r = $this->modx->db->getRow($rs)) {
                if (!isset($out[(int)$r['id']])) {
                    $out[(int)$r['id']] = true;
                    $level[] = (int)$r['id'];
                }
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ dati di GitHub (un file per repository)

    private function dataFile($repo)
    {
        return MODX_BASE_PATH . 'assets/cache/myrepo/' . preg_replace('/[^a-z0-9_.-]+/', '__', strtolower($repo)) . '.json';
    }

    private function data($repo)
    {
        $f = $repo !== '' ? $this->dataFile($repo) : '';
        $d = $f !== '' && is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($d) ? $d : null;
    }

    private function write($file, $content)
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        // scrittura su un file temporaneo: chi legge il catalogo non lo trova mai a metà
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $content) !== strlen($content)) {
            @unlink($tmp);
            return false;
        }
        @chmod($tmp, 0644);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * Legge da GitHub le versioni di un extra e aggiorna le TV della versione, della data e del download.
     * In caso di errore restano i dati letti prima.
     * @return array error (chiave + parametri, vuoto se riuscito), changes (nome TV => [prima, dopo]),
     *   clear (svuotare la cache del sito: sono cambiati i dati mostrati nelle pagine)
     */
    public function sync($id)
    {
        $docs = $this->extras((int)$id);
        if (!$docs) {
            return array('error' => array('err_not_extra'), 'changes' => array());
        }
        $doc = reset($docs);
        if ($doc['repo'] === '') {
            return array('error' => array(), 'changes' => array());
        }
        $github = new MyRepoGithub($this->http, $this->cfg['max']);
        $new = $github->fetch($doc['repo']);
        $old = $this->data($doc['repo']);
        $error = array();
        if ($new === null) {
            $error = $this->http->error;
            $new = $old === null ? array('versions' => array(), 'manifest' => array()) : $old;
            $new['error'] = $error;
        }
        if (!$this->write($this->dataFile($doc['repo']), json_encode($new, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE))) {
            return array('error' => array('err_write', 'assets/cache/myrepo/'), 'changes' => array());
        }
        if ($error) {
            return array('error' => $error, 'changes' => array(), 'clear' => false);
        }
        $changes = $this->saveTvs($doc, $new);
        $shown = function ($d) {
            return json_encode(array(isset($d['info']) ? $d['info'] : null, isset($d['versions']) ? $d['versions'] : null,
                $this->cfg['downloads'] === 'all' && isset($d['downloads']) ? (int)$d['downloads'] : 0));
        };
        $clear = $changes || $shown($old) !== $shown($new);
        if ($clear) {
            // prima la pagina nella cache di Evo: un plugin di cache che la rigenera subito deve trovarla aggiornata
            $this->modx->clearCache((int)$doc['id']);
            $this->modx->invokeEvent('OnMyRepoUpdate', array(
                'id'         => (int)$doc['id'],
                'repo'       => $doc['repo'],
                'version'    => empty($new['versions']) ? '' : $new['versions'][0]['version'],
                'oldVersion' => empty($old['versions']) ? '' : $old['versions'][0]['version'],
                'changes'    => $changes,
            ));
        }
        return array('error' => array(), 'changes' => $changes, 'clear' => $clear);
    }

    private function saveTvs(array $doc, array $data)
    {
        if (empty($data['versions']) || !empty($data['private'])) {
            return array(); // niente release né tag: valgono i valori scritti a mano
        }
        $last = $data['versions'][0];
        $db = $this->modx->db;
        $values = $this->modx->getFullTableName('site_tmplvar_contentvalues');
        $changes = array();
        foreach (array('version', 'date', 'file') as $field) {
            $tvs = $this->tvs();
            if (!isset($tvs[$field]) || $last[$field] === '') {
                continue;
            }
            $tv = $tvs[$field];
            $value = $last[$field];
            if ($field === 'date') {
                // nel formato data di Evo: con l'ora nelle TV di tipo data, senza nelle altre
                $value = $this->modx->toDateFormat(strtotime($value . ' UTC'), $tv['type'] === 'date' ? '' : 'dateOnly');
            }
            $old = isset($doc['tv'][$field]) ? $doc['tv'][$field] : '';
            if ($old === $value) {
                continue;
            }
            $assigned = $db->getValue($db->select('COUNT(*)', $this->modx->getFullTableName('site_tmplvar_templates'),
                'tmplvarid=' . (int)$tv['id'] . ' AND templateid=' . (int)$doc['template']));
            if (!$assigned) {
                continue;
            }
            $where = 'tmplvarid=' . (int)$tv['id'] . ' AND contentid=' . (int)$doc['id'];
            if ($db->getValue($db->select('COUNT(*)', $values, $where))) {
                $db->update(array('value' => $db->escape($value)), $values, $where);
            } else {
                $db->insert(array('tmplvarid' => (int)$tv['id'], 'contentid' => (int)$doc['id'], 'value' => $db->escape($value)), $values);
            }
            $changes[$tv['name']] = array($old, $value);
        }
        return $changes;
    }

    // ------------------------------------------------------------------ catalogo

    /** Percorso del file del catalogo, '' se il nome configurato non è valido */
    public function catalogFile()
    {
        $f = ltrim(str_replace('\\', '/', $this->cfg['catalog']), '/');
        if (!preg_match('~^[A-Za-z0-9_./-]+\.json$~', $f) || preg_match('~(^|/)\.~', $f)) {
            return '';
        }
        return MODX_BASE_PATH . $f;
    }

    public function catalogUrl()
    {
        return $this->siteUrl() . ltrim(str_replace('\\', '/', $this->cfg['catalog']), '/');
    }

    /** Data dell'ultima generazione, 0 se il catalogo non c'è (o non è di MyRepo) */
    public function catalogTime()
    {
        $f = $this->catalogFile();
        return $f !== '' && $this->ours($f) ? (int)filemtime($f) : 0;
    }

    private function ours($file)
    {
        $d = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        return is_array($d) && isset($d['generator']) && strpos((string)$d['generator'], 'MyRepo') === 0;
    }

    private function siteUrl()
    {
        $u = method_exists($this->modx, 'getConfig') ? $this->modx->getConfig('site_url') : '';
        return $u ? $u : $this->modx->config['site_url'];
    }

    private function absolute($url)
    {
        $url = trim((string)$url);
        if ($url === '' || preg_match('~^https?://$~i', $url)) {
            return '';
        }
        if (preg_match('~^https?://~i', $url)) {
            return str_replace(' ', '%20', $url);
        }
        return preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $url) ? '' : $this->siteUrl() . str_replace(' ', '%20', ltrim($url, '/'));
    }

    /**
     * Voce del catalogo di un extra. Precedenza: TV compilata, poi evo-extra.json, poi dati della pagina
     * (sommario e descrizione compresi).
     * @return array package (null = escluso), problems (chiavi + parametri), data (ultima lettura, 0 = mai)
     */
    private function package(array $doc)
    {
        $tv = array_merge(array_fill_keys(self::$fields, ''), $doc['tv']);
        $data = $this->data($doc['repo']);
        $m = $data && isset($data['manifest']) ? $data['manifest'] : array();
        $man = function ($key) use ($m) {
            return isset($m[$key]) && is_scalar($m[$key]) ? trim((string)$m[$key]) : '';
        };
        $text = function ($s) {
            return trim(html_entity_decode(strip_tags((string)$s), ENT_QUOTES, 'UTF-8'));
        };
        $first = function (array $values) {
            foreach ($values as $v) {
                if ((string)$v !== '') {
                    return (string)$v;
                }
            }
            return '';
        };
        $problems = array();
        if ($doc['repo'] === '' && $tv['github'] !== '') {
            $problems[] = array('p_repo', $tv['github']);
        } elseif ($doc['repo'] !== '' && !$data) {
            $problems[] = array('p_never');
        }
        if (!empty($data['error'])) {
            $problems[] = $data['error'];
        }
        if (!empty($data['private'])) {
            $problems[] = array('p_private');
            return array('package' => null, 'problems' => $problems, 'data' => $data, 'manual' => false);
        }

        if (!empty($data['manifest_error'])) {
            $problems[] = array('p_manifest');
        }
        $reason = self::yes($tv['hidden']) ? 'f_tv' : $this->hidden($data);
        if ($reason !== '') {
            return array('package' => null, 'problems' => $problems, 'data' => $data, 'manual' => false, 'filter' => $reason);
        }

        $versions = array();
        foreach ($data && !empty($data['versions']) ? $data['versions'] : array() as $v) {
            // release note (Markdown) solo per l'ultima versione: è quella che mostra MyExtras, e il catalogo resta leggero
            if ($versions || !isset($v['notes'])) {
                unset($v['notes']);
            } elseif (strlen($v['notes']) > 30000) {
                $v['notes'] = function_exists('mb_strcut') ? mb_strcut($v['notes'], 0, 30000, 'UTF-8') : substr($v['notes'], 0, 30000);
            }
            $versions[] = array_filter($v, 'strlen');
        }
        $manual = !$versions;
        if ($manual) {
            $file = $this->absolute($tv['file']);
            if ($file !== '' && $tv['version'] !== '') {
                $versions[] = array_filter(array('version' => MyRepoGithub::cleanVersion($tv['version']), 'date' => $tv['date'], 'file' => $file), 'strlen');
            } else {
                $problems[] = array('p_no_versions');
            }
        }

        $title = $text($doc['pagetitle']);
        $type = $first(array($tv['type'], $man('type')));
        if (!preg_match('/^(snippet|plugin|module|chunk|template|tv|bundle|package|(manager )?theme)s?$/i', $type)) {
            $problems[] = $type === '' ? array('p_no_type') : array('p_type', $type);
        }
        // senza immagine MyExtras mostra quella del tipo
        $image = $this->cfg['images'] === 'none' ? '' : $this->absolute($tv['image']);
        if ($image === '' && $this->cfg['images'] === 'all' && $man('image') !== '') {
            $image = preg_match('~^https?://~i', $man('image')) ? $man('image')
                : MyRepoGithub::$raw . '/' . $doc['repo'] . '/HEAD/' . ltrim($man('image'), '/');
        }
        $page = $this->modx->makeUrl((int)$doc['id'], '', '', 'full');
        $owner = $doc['repo'] !== '' ? strtok($doc['repo'], '/') : '';
        $p = array(
            'id'           => $doc['alias'] !== '' ? $doc['alias'] : 'extra-' . $doc['id'],
            'title'        => $title,
            'type'         => $type,
            // un tema si riconosce tra gli extra installati dal suo plugin
            'element_type' => $first(array($man('element_type'), preg_match('/^(manager )?themes?$/i', $type) ? 'plugin' : '')),
            'name_in_evo'  => $first(array($tv['name'], $man('name_in_evo'), $man('name_in_modx'), $title)),
            'category'     => str_replace('||', ', ', $first(array($tv['category'], $man('category')))),
            'description'  => $first(array($man('description'), $text($doc['introtext']), $text($doc['description']))),
            'author'       => $first(array($man('author'), $this->cfg['author'], $owner)),
            'image'        => $image,
            'homepage'     => $doc['repo'] !== '' && $this->cfg['homepage'] !== 'page' ? MyRepoGithub::$web . '/' . $doc['repo'] : $page,
            'readme'       => $doc['repo'] !== '' ? MyRepoGithub::$raw . '/' . $doc['repo'] . '/HEAD/README.md' : '',
        );
        $p = array_filter($p, 'strlen');
        if (self::yes($tv['favorite'])) {
            $p['favorite'] = true;
        }
        if (self::yes($tv['featured'])) {
            $p['featured'] = true;
        }
        $downloads = self::baseDownloads($tv['downloads']) + (isset($data['downloads']) ? (int)$data['downloads'] : 0);
        if ($this->cfg['downloads'] === 'all' && $downloads) {
            $p['downloads'] = $downloads;
        }
        $p['versions'] = $versions;
        return array('package' => $versions ? $p : null, 'problems' => $problems, 'data' => $data, 'manual' => $manual);
    }

    /** Esclusione che dipende dai dati di GitHub: repository archiviato, "hidden" in evo-extra.json (come in MyExtras) */
    private function hidden($data)
    {
        if ($this->cfg['archived'] && !empty($data['archived'])) {
            return 'f_archived';
        }
        return isset($data['manifest']['hidden']) && self::yes($data['manifest']['hidden']) ? 'f_manifest' : '';
    }

    /** Valore sì/no di una TV o del manifest */
    private static function yes($v)
    {
        return is_scalar($v) && !in_array(strtolower(trim((string)$v)), array('', '0', 'false', 'no', 'off', 'n'), true);
    }

    /** Righe per il pannello, comprese quelle escluse dai filtri */
    public function rows()
    {
        $rows = array();
        foreach ($this->extras(0, true) as $id => $doc) {
            $r = $doc['filter'] !== '' ? array('package' => null, 'problems' => array(), 'manual' => false, 'filter' => $doc['filter'])
                : $this->package($doc);
            $p = $r['package'];
            $last = $p ? $p['versions'][0] : array();
            $type = $p && isset($p['type']) ? $p['type'] : '';
            $data = $this->data($doc['repo']);
            // vuoto se nessuna release ha uno ZIP allegato: GitHub non conta gli archivi dei tag
            $downloads = isset($data['downloads']) ? (int)$data['downloads'] : 0;
            $attached = !empty($data['versions'][0]['file']) && strpos($data['versions'][0]['file'], '/releases/download/') !== false;
            $base = self::baseDownloads(isset($doc['tv']['downloads']) ? $doc['tv']['downloads'] : '');
            if (!$p) { // esclusi: il tipo serve comunque al filtro del pannello
                $type = !empty($doc['tv']['type']) ? $doc['tv']['type']
                    : (isset($data['manifest']['type']) && is_string($data['manifest']['type']) ? $data['manifest']['type'] : '');
            }
            $rows[] = array(
                'id'       => $id,
                'title'    => html_entity_decode((string)$doc['pagetitle'], ENT_QUOTES, 'UTF-8'),
                'url'      => $this->modx->makeUrl((int)$id, '', '', 'full'),
                'repo'     => $doc['repo'],
                'type'     => $type,
                'category' => $p && isset($p['category']) ? $p['category'] : '',
                'image'    => $p && isset($p['image']) ? $p['image'] : '',
                'description' => $p && isset($p['description']) ? $p['description'] : '',
                'file'     => isset($last['file']) ? $last['file'] : '',
                'favorite' => !empty($p['favorite']),
                'featured' => !empty($p['featured']),
                'version'  => isset($last['version']) ? $last['version'] : '',
                'date'     => !isset($last['date']) ? '' : ($r['manual'] ? preg_replace('/\s.*$/', '', $last['date'])
                    : $this->modx->toDateFormat(strtotime($last['date'] . ' UTC'), 'dateOnly')),
                // per l'ordinamento della colonna
                'sort_date' => !isset($last['date']) ? '' : ($r['manual'] ? (($t = (int)$this->modx->toTimeStamp($last['date'])) ? date('Y-m-d H:i:s', $t) : '') : $last['date']),
                'versions' => $p ? count($p['versions']) : 0,
                'downloads' => $downloads || $attached || $base ? $base + $downloads : '',
                // partenza + GitHub ("–" se nessuno ZIP allegato)
                'downloads_detail' => $this->cfg['downloads_detail'],
                'downloads_sum' => $base ? $base . ' + ' . ($downloads || $attached ? $downloads : '–') : '',
                'manual'   => $r['manual'],
                'included' => $p !== null,
                'problems' => $r['problems'],
                'filter'   => isset($r['filter']) ? $r['filter'] : '',
                // escluso per la pagina: GitHub non viene letto
                'skip'     => $doc['filter'] !== '',
            );
        }
        return $rows;
    }

    /** Genera il catalogo. @return array error (chiave + parametri, vuoto se riuscito), count */
    public function build()
    {
        $file = $this->catalogFile();
        if ($file === '') {
            return array('error' => array('err_catalog_name', $this->cfg['catalog']), 'count' => 0);
        }
        if (is_file($file) && !$this->ours($file)) {
            return array('error' => array('err_catalog_foreign', $this->cfg['catalog']), 'count' => 0);
        }
        $packages = array();
        $pages = array();
        foreach ($this->extras() as $id => $doc) {
            $r = $this->package($doc);
            if ($p = $r['package']) {
                if (isset($packages[strtolower($p['id'])])) {
                    $p['id'] .= '-' . $id; // stesso alias in cartelle diverse
                }
                $packages[strtolower($p['id'])] = $p;
                $pages[strtolower($p['id'])] = $id;
            }
        }
        // un oggetto, così le modifiche di un plugin arrivano qui e al plugin successivo
        $catalog = new stdClass();
        $catalog->packages = $packages;
        $catalog->pages = $pages;
        $this->modx->invokeEvent('OnBeforeMyRepoSave', array('catalog' => $catalog));
        $packages = is_array($catalog->packages) ? $catalog->packages : $packages;
        if (!$packages) {
            return array('error' => array('err_empty'), 'count' => 0); // mai sostituire un catalogo con uno vuoto
        }
        $json = json_encode(array(
            'generator' => 'MyRepo ' . MYREPO_VERSION,
            'updated'   => gmdate('Y-m-d\TH:i:s\Z'),
            'packages'  => array_values($packages),
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!$this->write($file, $json)) {
            return array('error' => array('err_write', $this->cfg['catalog']), 'count' => 0);
        }
        $this->modx->invokeEvent('OnMyRepoSave', array('file' => $file, 'url' => $this->catalogUrl(), 'count' => count($packages)));
        return array('error' => array(), 'count' => count($packages));
    }

    // ------------------------------------------------------------------ eventi

    /**
     * Registra gli eventi di MyRepo, così i plugin li possono usare (gruppo "MyRepo" nella scheda degli eventi):
     *  OnMyRepoUpdate      dopo la lettura di un extra da GitHub, se è cambiato qualcosa: $id, $repo, $version, $oldVersion, $changes
     *  OnBeforeMyRepoSave  prima di scrivere il catalogo: $catalog->packages (modificabile), $catalog->pages (id extra => id risorsa)
     *  OnMyRepoSave        dopo averlo scritto: $file, $url, $count
     */
    public function registerEvents()
    {
        $names = array('OnMyRepoUpdate', 'OnBeforeMyRepoSave', 'OnMyRepoSave');
        $table = $this->modx->getFullTableName('system_eventnames');
        $rs = $this->modx->db->select('name', $table, "name IN ('" . implode("','", $names) . "')");
        $found = array();
        while ($r = $this->modx->db->getRow($rs)) {
            $found[] = $r['name'];
        }
        foreach (array_diff($names, $found) as $n) {
            $this->modx->db->insert(array('name' => $n, 'service' => 6, 'groupname' => 'MyRepo'), $table);
        }
    }

    // ------------------------------------------------------------------ snippet

    /**
     * Dati di GitHub per la pagina di un extra (snippet MyRepo), solo dalla cache: nessuna richiesta di rete.
     * Vale anche per le pagine escluse dal catalogo. null = pagina senza repository, o repository privato.
     */
    public function pageData($id)
    {
        $tvs = $this->tvs();
        if (!isset($tvs['github'])) {
            return null;
        }
        $repo = MyRepoGithub::repo($this->modx->db->getValue($this->modx->db->select('value',
            $this->modx->getFullTableName('site_tmplvar_contentvalues'),
            'tmplvarid=' . (int)$tvs['github']['id'] . ' AND contentid=' . (int)$id)));
        if ($repo === '') {
            return null;
        }
        $data = $this->data($repo);
        if (!empty($data['private'])) {
            return null;
        }
        $data = array_merge(array('versions' => array(), 'info' => array(), 'downloads' => 0), (array)$data, array('repo' => $repo));
        if ($this->cfg['downloads'] !== 'all') {
            $data['downloads'] = 0;
        } elseif (isset($tvs['downloads'])) {
            $data['downloads'] += self::baseDownloads($this->modx->db->getValue($this->modx->db->select('value',
                $this->modx->getFullTableName('site_tmplvar_contentvalues'),
                'tmplvarid=' . (int)$tvs['downloads']['id'] . ' AND contentid=' . (int)$id)));
        }
        return $data;
    }

    // ------------------------------------------------------------------ plugin

    /** Eventi delle risorse. Non fa nulla finché il catalogo non è stato generato una prima volta dal modulo. */
    public function onEvent($name, $id)
    {
        if (!$this->catalogTime()) {
            return;
        }
        $log = array();
        if (($name === 'OnDocFormSave' || $name === 'OnDocPublished') && $id && $this->extras($id)) {
            $r = $this->sync($id);
            if ($r['error']) {
                $log[] = $r['error'];
            }
            if (!empty($r['clear'])) {
                $this->modx->clearCache('full');
            }
        }
        $b = $this->build();
        if ($b['error']) {
            $log[] = $b['error'];
        }
        if ($log) {
            $lang = self::lang('english');
            foreach ($log as $e) {
                $this->modx->logEvent(0, 2, htmlspecialchars('Resource ' . (int)$id . ': ' . self::text($lang, $e), ENT_QUOTES, 'UTF-8'), 'MyRepo');
            }
        }
    }

    // ------------------------------------------------------------------ lingue

    /**
     * Testi nella lingua indicata, con l'inglese come base. Evo 1.4 usa nomi ("italian", "russian-UTF8"),
     * Evo 3 e lo snippet codici ("it", "ru").
     */
    public static function lang($name)
    {
        $names = array('english' => 'en', 'italian' => 'it', 'german' => 'de', 'spanish' => 'es', 'francais' => 'fr',
            'nederlands' => 'nl', 'russian' => 'ru', 'ukrainian' => 'uk');
        $n = preg_replace('/[-_].*$/', '', strtolower(trim((string)$name)));
        $code = isset($names[$n]) ? $names[$n] : (in_array($n, $names, true) ? $n : 'en');
        $dir = dirname(__DIR__) . '/lang/';
        $L = include $dir . 'en.php';
        return $code === 'en' ? $L : array_merge($L, include $dir . $code . '.php');
    }

    public static function text(array $lang, array $msg)
    {
        $key = array_shift($msg);
        return vsprintf(isset($lang[$key]) ? $lang[$key] : $key, $msg);
    }
}
