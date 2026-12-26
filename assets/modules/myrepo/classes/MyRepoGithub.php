<?php
/**
 * MyRepoGithub — dati di un repository GitHub: manifest evo-extra.json, release (o tag), ZIP da scaricare.
 */
class MyRepoGithub
{
    /** Indirizzi (modificabili solo per i test) */
    public static $api = 'https://api.github.com';
    public static $raw = 'https://raw.githubusercontent.com';
    public static $web = 'https://github.com';

    private $http;
    private $max;

    public function __construct(MyRepoHttp $http, $maxVersions = 10)
    {
        $this->http = $http;
        $this->max = max(1, (int)$maxVersions);
    }

    /** "owner/repo" da "owner/repo" o da un indirizzo github.com; '' se non valido */
    public static function repo($value)
    {
        $v = trim((string)$value);
        $v = preg_replace('~^(?:https?://)?(?:www\.)?github\.com/~i', '', $v);
        $v = preg_replace('~[?#].*$~', '', $v);
        if (!preg_match('~^([A-Za-z0-9-]+)/([A-Za-z0-9_.-]+)(?:/.*)?$~', $v, $m)) {
            return '';
        }
        $name = preg_replace('~\.git$~i', '', $m[2]);
        return $name === '' || $name === '.' || $name === '..' ? '' : $m[1] . '/' . $name;
    }

    /**
     * @return array|null null = errore (vedi MyRepoHttp::$error), da non salvare al posto dei dati precedenti
     *   array: repo, private, manifest, versions[version, date (AAAA-MM-GG HH:MM:SS o ''), file, sha256, notes],
     *   info[stars, forks, issues, license, pushed], archived, downloads, checked
     */
    public function fetch($repo)
    {
        $out = array('repo' => $repo, 'private' => false, 'archived' => false, 'info' => array(), 'manifest' => array(), 'versions' => array(),
            'downloads' => 0, 'checked' => time());

        // dati del repository: riquadro GitHub delle pagine, archiviato; con il token si leggono anche i propri repository
        // privati, che non devono finire in un catalogo pubblico
        $r = $this->http->getJson(self::$api . '/repos/' . $repo);
        if ($r === null) {
            return null;
        }
        if (!empty($r['private'])) {
            $out['private'] = true;
            return $out;
        }
        $out['archived'] = !empty($r['archived']);
        $spdx = isset($r['license']['spdx_id']) ? (string)$r['license']['spdx_id'] : '';
        $out['info'] = array(
            'stars'   => isset($r['stargazers_count']) ? (int)$r['stargazers_count'] : 0,
            'forks'   => isset($r['forks_count']) ? (int)$r['forks_count'] : 0,
            'issues'  => isset($r['open_issues_count']) ? (int)$r['open_issues_count'] : 0, // GitHub conta anche le pull request
            'license' => $spdx === 'NOASSERTION' ? '' : $spdx,
            'pushed'  => self::date(isset($r['pushed_at']) ? $r['pushed_at'] : ''),
        );

        $releases = $this->http->getJson(self::$api . '/repos/' . $repo . '/releases?per_page=100'); // il massimo: il totale dei download le conta tutte
        if ($releases === null) {
            return null;
        }

        $body = $this->http->get(self::$raw . '/' . $repo . '/HEAD/evo-extra.json', 'text/plain');
        if ($body === null && $this->http->code !== 404) {
            return null;
        }
        $m = $body === null ? null : json_decode($body, true);
        $out['manifest'] = is_array($m) ? $m : array();
        $out['manifest_error'] = $body !== null && !is_array($m); // JSON non valido: anche MyExtras lo ignora
        $wanted = isset($out['manifest']['asset']) && is_string($out['manifest']['asset']) ? $out['manifest']['asset'] : '';

        $stable = array();
        $pre = array();
        foreach ($releases as $rel) {
            if (!is_array($rel) || !empty($rel['draft']) || empty($rel['tag_name'])) {
                continue;
            }
            $v = array(
                'version' => self::cleanVersion($rel['tag_name']),
                'date'    => self::date(isset($rel['published_at']) ? $rel['published_at'] : ''),
                'file'    => '',
                'sha256'  => '',
                'notes'   => isset($rel['body']) ? trim((string)$rel['body']) : '',
            );
            foreach (isset($rel['assets']) ? (array)$rel['assets'] : array() as $a) {
                $out['downloads'] += isset($a['download_count']) ? (int)$a['download_count'] : 0;
                $match = $wanted !== '' ? fnmatch($wanted, $a['name']) : strtolower(substr($a['name'], -4)) === '.zip';
                if ($v['file'] === '' && $match) {
                    $v['file'] = $a['browser_download_url'];
                    if (isset($a['digest']) && preg_match('/^sha256:([0-9a-f]{64})$/i', (string)$a['digest'], $d)) {
                        $v['sha256'] = strtolower($d[1]);
                    }
                }
            }
            if ($v['file'] === '') {
                $v['file'] = $this->archive($repo, $rel['tag_name']);
            }
            if (!empty($rel['prerelease'])) {
                $pre[] = $v;
            } else {
                $stable[] = $v;
            }
        }
        // le pre-release solo se non c'è altro: altrimenti MyExtras le proporrebbe come aggiornamento
        $versions = $stable ? $stable : $pre;

        if (!$versions) {
            $tags = $this->http->getJson(self::$api . '/repos/' . $repo . '/tags?per_page=100');
            if ($tags === null) {
                return null;
            }
            foreach ($tags as $t) {
                if (!empty($t['name'])) {
                    $versions[] = array('version' => self::cleanVersion($t['name']), 'date' => '',
                        'file' => $this->archive($repo, $t['name']), 'sha256' => '');
                }
            }
        }
        // la più recente per data, non per numero: un numero sbagliato (2.0.41 al posto di 2.0.4.1) resterebbe per sempre
        // l'ultima versione. I tag non hanno data: per loro conta il numero.
        usort($versions, function ($a, $b) {
            return strcmp($b['date'], $a['date']) ?: version_compare($b['version'], $a['version']);
        });
        $out['versions'] = array_slice($versions, 0, $this->max);
        return $out;
    }

    private function archive($repo, $tag)
    {
        return self::$web . '/' . $repo . '/archive/refs/tags/' . str_replace('%2F', '/', rawurlencode($tag)) . '.zip';
    }

    /** "v1.2", "v 1.2" → "1.2" */
    public static function cleanVersion($v)
    {
        return preg_replace('/^v[\s.]*(?=\d)/i', '', trim((string)$v));
    }

    /** Data ISO di GitHub (UTC) → "AAAA-MM-GG HH:MM:SS" (UTC) */
    private static function date($iso)
    {
        $ts = strtotime((string)$iso);
        return $ts ? gmdate('Y-m-d H:i:s', $ts) : '';
    }
}
