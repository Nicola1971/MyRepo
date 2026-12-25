<?php
/** MyRepoPage — blocchi dello snippet MyRepo per la pagina di un extra: github, changelog */
class MyRepoPage
{
    private $modx;
    private $data;
    private $opt;
    private $L;

    private static $labels = array(
        'en' => array('stars' => 'Stars', 'forks' => 'Forks', 'issues' => 'Open issues', 'license' => 'License',
            'pushed' => 'Last commit', 'report' => 'Report an issue', 'download' => 'Download', 'all' => 'All releases on GitHub'),
        'it' => array('stars' => 'Stelle', 'forks' => 'Fork', 'issues' => 'Issue aperte', 'license' => 'Licenza',
            'pushed' => 'Ultimo commit', 'report' => 'Segnala un problema', 'download' => 'Scarica', 'all' => 'Tutte le release su GitHub'),
    );

    public function __construct($modx, array $data, array $opt)
    {
        $this->modx = $modx;
        $this->data = $data;
        $this->opt = $opt;
        $lang = isset($opt['lang']) ? strtolower(trim((string)$opt['lang'])) : 'en';
        $this->L = self::$labels[isset(self::$labels[$lang]) ? $lang : 'en'];
    }

    /** Codice dello snippet */
    public static function snippet($modx, array $opt)
    {
        $repo = MyRepo::fromModule($modx);
        if (!$repo) {
            return '';
        }
        $id = !empty($opt['id']) ? (int)$opt['id'] : (int)$modx->documentIdentifier;
        $data = $repo->pageData($id);
        if (!$data) {
            return '';
        }
        $page = new self($modx, $data, $opt);
        return isset($opt['show']) && strtolower(trim((string)$opt['show'])) === 'github' ? $page->github() : $page->changelog();
    }

    /** Testo per l'HTML. Le parentesi diventano entità: un tag di Evo scritto su GitHub non deve essere eseguito dal sito */
    private function h($s)
    {
        return self::inert(htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'));
    }

    private static function inert($html)
    {
        return strtr($html, array('[' => '&#91;', ']' => '&#93;', '{' => '&#123;', '}' => '&#125;'));
    }

    private function date($utc)
    {
        return $utc === '' || $utc === null ? '' : $this->modx->toDateFormat(strtotime($utc . ' UTC'), 'dateOnly');
    }

    /**
     * Template di un parametro: nome di un chunk, oppure "@FILE:" con un file di assets/snippets/myrepo/tpl/ o con un
     * percorso dalla root del sito. Se manca o non si trova, quello predefinito.
     */
    private function tpl($opt, $default)
    {
        $dir = MODX_BASE_PATH . 'assets/snippets/myrepo/tpl/';
        $name = isset($this->opt[$opt]) ? trim((string)$this->opt[$opt]) : '';
        $tpl = '';
        if (stripos($name, '@FILE:') === 0) {
            $file = str_replace('\\', '/', trim(substr($name, 6)));
            if (preg_match('~\.(html?|tpl)$~i', $file) && strpos($file, '..') === false) {
                $path = strpos($file, '/') === false ? $dir . $file : MODX_BASE_PATH . ltrim($file, '/');
                $tpl = is_file($path) ? (string)file_get_contents($path) : '';
            }
        } elseif ($name !== '') {
            $tpl = (string)$this->modx->getChunk($name);
        }
        if ($tpl === '') {
            $tpl = (string)@file_get_contents($dir . $default);
        }
        return $tpl;
    }

    private function fill($tpl, array $ph)
    {
        // parti facoltative: <!-- if nome --> ... <!-- /if nome -->; quelle interne a un'altra si trattano al giro successivo
        do {
            $tpl = preg_replace_callback('~<!--\s*if (\w+)\s*-->(.*?)<!--\s*/if \1\s*-->~s', function ($m) use ($ph) {
                return isset($ph[$m[1]]) && trim((string)$ph[$m[1]]) !== '' ? $m[2] : '';
            }, $tpl, -1, $n);
        } while ($n);
        $r = array();
        foreach ($this->L as $k => $v) {
            $r['[+l_' . $k . '+]'] = $v;
        }
        foreach ($ph as $k => $v) {
            $r['[+' . $k . '+]'] = (string)$v;
        }
        return strtr($tpl, $r);
    }

    public function github()
    {
        $i = $this->data['info'];
        $url = 'https://github.com/' . $this->data['repo'];
        $ph = array(
            'repo'       => $this->h($this->data['repo']),
            'url'        => $this->h($url),
            'issues_url' => $this->h($url . '/issues'),
            'stars'      => $i ? $i['stars'] : '',
            'forks'      => $i ? $i['forks'] : '',
            'issues'     => $i ? $i['issues'] : '',
            'license'    => $i ? $this->h($i['license']) : '',
            'pushed'     => $i ? $this->h($this->date($i['pushed'])) : '',
            'updated'    => !empty($this->data['checked']) ? $this->h($this->modx->toDateFormat($this->data['checked'], 'dateOnly')) : '',
        );
        return $this->fill($this->tpl('tpl', 'github.html'), $ph);
    }

    public function changelog()
    {
        $versions = $this->data['versions'];
        $limit = isset($this->opt['limit']) ? (int)$this->opt['limit'] : 0;
        if ($limit > 0) {
            $versions = array_slice($versions, 0, $limit);
        }
        if (!$versions) {
            return '';
        }
        $first = !isset($this->opt['open']) || !in_array(strtolower(trim((string)$this->opt['open'])), array('0', 'no', 'false'), true);
        $row = $this->tpl('tpl', 'changelog.row.html');
        $rows = '';
        foreach ($versions as $n => $v) {
            $ph = array(
                'version'  => $this->h($v['version']),
                'date'     => $this->h($this->date($v['date'])),
                'date_iso' => $this->h(substr($v['date'], 0, 10)),
                'file'     => $this->h($v['file']),
                'notes'    => $this->notes(isset($v['notes']) ? $v['notes'] : '', $v['version']),
                'open'     => $n === 0 && $first ? 'open' : '',
                'num'      => $n + 1,
            );
            $rows .= $this->fill($row, $ph);
        }
        $all = $this->h('https://github.com/' . $this->data['repo'] . '/releases');
        return $this->fill($this->tpl('outerTpl', 'changelog.outer.html'), array('rows' => $rows, 'releases_url' => $all));
    }

    /** Note della release: Markdown → HTML sicuro */
    private function notes($md, $version)
    {
        // il titolo iniziale che ripete la versione ("## MyExtras 1.7.0") è già nell'intestazione
        $md = preg_replace('/\A\s*#{1,6}[^\r\n]*' . preg_quote($version, '/') . '[^\r\n]*(?:\R|\z)/', '', (string)$md);
        if (trim($md) === '') {
            return '';
        }
        if (!class_exists('Parsedown')) {
            require_once __DIR__ . '/lib/Parsedown.php';
        }
        $p = new Parsedown();
        $p->setSafeMode(true);
        $p->setBreaksEnabled(true);
        $html = $p->text($md);
        // titoli più piccoli, per non alterare la struttura e l'indice della pagina
        $html = preg_replace('~<(/?)h[1-3]\b~', '<$1h5', $html);
        $html = preg_replace('~<(/?)h[46]\b~', '<$1h6', $html);
        $html = str_replace('<img ', '<img class="img-fluid" loading="lazy" ', $html);
        return self::inert($html);
    }
}
