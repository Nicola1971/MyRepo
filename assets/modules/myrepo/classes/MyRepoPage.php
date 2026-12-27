<?php
/** MyRepoPage — blocchi dello snippet MyRepo per la pagina di un extra: github, changelog */
class MyRepoPage
{
    private $modx;
    private $data;
    private $opt;
    private $L;

    public function __construct($modx, array $data, array $opt)
    {
        $this->modx = $modx;
        $this->data = $data;
        $this->opt = $opt;
        $this->L = MyRepo::lang(isset($opt['lang']) ? $opt['lang'] : 'en');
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
            if (strpos($k, 'l_') === 0) {
                $r['[+' . $k . '+]'] = $v;
            }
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
            'downloads'  => !empty($this->data['downloads']) ? (int)$this->data['downloads'] : '',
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

    /** Note della release: Markdown (anche con HTML, come su GitHub) → HTML ripulito */
    private function notes($md, $version)
    {
        if (trim((string)$md) === '') {
            return '';
        }
        if (!class_exists('Parsedown')) {
            require_once __DIR__ . '/lib/Parsedown.php';
        }
        $p = new Parsedown();
        $p->setBreaksEnabled(true);
        $html = $this->clean($p->text($md));
        // il titolo iniziale che ripete la versione ("## MyExtras 1.7.0") è già nell'intestazione
        $html = preg_replace('~\A\s*<(h[1-6])\b[^>]*>(?:(?!</h).)*' . preg_quote($version, '~') . '(?:(?!</h).)*</\1>\s*~su', '', $html);
        // titoli più piccoli, per non alterare la struttura e l'indice della pagina
        $html = preg_replace('~<(/?)h[1-3]\b~', '<$1h5', $html);
        $html = preg_replace('~<(/?)h[46]\b~', '<$1h6', $html);
        $html = str_replace('<img ', '<img class="img-fluid" loading="lazy" ', $html);
        $html = preg_replace('~<table\b~', '<table class="table table-sm"', $html);
        return self::inert($html);
    }

    /** Solo tag e attributi innocui: niente script, stili, eventi o "javascript:"; link e immagini relativi verso GitHub */
    private function clean($html)
    {
        if (!class_exists('DOMDocument')) {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8', false));
        }
        $tags = array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'code', 'pre',
            'blockquote', 'ul', 'ol', 'li', 'a', 'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span', 'sup', 'sub',
            'kbd', 'details', 'summary');
        $drop = array('script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta',
            'title', 'template', 'noscript', 'svg', 'math');
        $attrs = array('href', 'src', 'alt', 'title', 'width', 'height', 'align', 'colspan', 'rowspan', 'start');
        $base = 'https://github.com/' . $this->data['repo'] . '/';
        $doc = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        // gli eventuali <html> e <body> delle note (testo incollato da un editor) sono solo contenitori
        $html = preg_replace('~</?(?:html|head|body)\b[^>]*>~i', '', $html);
        $doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }
        $walk = function ($node) use (&$walk, $tags, $drop, $attrs, $base) {
            foreach (iterator_to_array($node->childNodes) as $c) {
                if ($c->nodeType === XML_TEXT_NODE) {
                    continue;
                }
                $tag = strtolower($c->nodeName);
                if ($c->nodeType !== XML_ELEMENT_NODE || in_array($tag, $drop, true)) {
                    $node->removeChild($c);
                    continue;
                }
                $walk($c);
                if (!in_array($tag, $tags, true)) {
                    while ($c->firstChild) {
                        $node->insertBefore($c->firstChild, $c);
                    }
                    $node->removeChild($c);
                    continue;
                }
                foreach (iterator_to_array($c->attributes) as $a) {
                    $lang = $tag === 'code' && $a->nodeName === 'class' && strpos($a->nodeValue, 'language-') === 0;
                    if (!$lang && !in_array(strtolower($a->nodeName), $attrs, true)) {
                        $c->removeAttribute($a->nodeName);
                    }
                }
                foreach (array('href' => 'blob/HEAD/', 'src' => 'raw/HEAD/') as $name => $dir) {
                    if (!$c->hasAttribute($name)) {
                        continue;
                    }
                    $url = trim($c->getAttribute($name));
                    if (!preg_match('~^(?:https?://|mailto:|#)~i', $url)) {
                        $url = $url === '' || preg_match('~^(?:[^/?#]*:|//)~', $url) ? '' : $base . $dir . ltrim(preg_replace('~^\./~', '', $url), '/');
                    }
                    if ($url === '') {
                        $c->removeAttribute($name);
                    } else {
                        $c->setAttribute($name, $url);
                    }
                }
            }
        };
        $walk($body);
        $out = '';
        foreach ($body->childNodes as $c) {
            $out .= $doc->saveHTML($c);
        }
        return trim($out);
    }
}
