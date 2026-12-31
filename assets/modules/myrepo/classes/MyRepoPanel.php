<?php
/** MyRepoPanel — pagina del modulo e azioni chieste dal browser (list, sync, build, pdf) */
class MyRepoPanel
{
    private $modx;
    private $repo;
    private $lang;

    public function __construct($modx, MyRepo $repo)
    {
        $this->modx = $modx;
        $this->repo = $repo;
        $this->lang = MyRepo::lang($this->config('manager_language'));
    }

    private function config($key)
    {
        return isset($this->modx->config[$key]) ? $this->modx->config[$key] : '';
    }

    public function handle($action)
    {
        if (empty($_SESSION['myrepo_token'])) {
            $_SESSION['myrepo_token'] = bin2hex(random_bytes(16));
        }
        $token = $_SESSION['myrepo_token'];
        if ($action === '') {
            $this->repo->registerEvents();
            $this->page($token);
            return;
        }
        // le letture da GitHub possono durare: la sessione aperta bloccherebbe le altre schede del manager
        session_write_close();
        if (!isset($_POST['myrepo_token']) || !is_string($_POST['myrepo_token']) || !hash_equals($token, $_POST['myrepo_token'])) {
            $this->json(array('error' => $this->lang['err_token']));
        }
        if ($action === 'list') {
            $this->json($this->listing());
        }
        if ($action === 'sync') {
            $r = $this->repo->sync(isset($_POST['item']) ? (int)$_POST['item'] : 0);
            $this->json(array('error' => $r['error'] ? MyRepo::text($this->lang, $r['error']) : '', 'changes' => (object)$r['changes'], 'clear' => !empty($r['clear']),
                'stop' => $r['error'] && in_array($r['error'][0], array('err_limit', 'err_limit_token', 'err_token_invalid', 'err_write'), true)));
        }
        if ($action === 'build') {
            if (!empty($_POST['clear'])) {
                $this->modx->clearCache('full'); // le pagine mostrano le TV aggiornate
            }
            $b = $this->repo->build();
            $this->json(array_merge($this->listing(), array(
                'error' => $b['error'] ? MyRepo::text($this->lang, $b['error']) : '',
                'done'  => sprintf($this->lang['done'], $b['count']),
            )));
        }
        if ($action === 'pdf') {
            $this->pdf();
        }
        $this->json(array('error' => 'action'));
    }

    /** PDF dell'esportazione: colonne e righe arrivano dal browser, già filtrate e ordinate (JSON in base64: Evo ripulisce i tag nei POST) */
    private function pdf()
    {
        $d = isset($_POST['data']) && is_string($_POST['data']) ? json_decode((string)base64_decode($_POST['data']), true) : null;
        if (empty($d['head']) || !isset($d['rows'], $d['about']) || !is_array($d['head']) || !is_array($d['rows'])) {
            $this->json(array('error' => $this->lang['err_answer']));
        }
        if (!function_exists('mb_ord')) {
            $this->json(array('error' => $this->lang['err_mbstring']));
        }
        require_once __DIR__ . '/MyRepoPdf.php';
        $pdf = new MyRepoPdf($this->config('site_name'), array((string)$d['about']), array_values($d['head']));
        foreach ($d['rows'] as $row) {
            $pdf->row((array)$row);
        }
        $content = $pdf->finish();
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Cache-Control: no-store');
        echo $content;
        exit;
    }

    private function listing()
    {
        $rows = $this->repo->rows();
        foreach ($rows as $i => $r) {
            $rows[$i]['filter'] = $r['filter'] !== '' ? $this->lang[$r['filter']] : '';
            foreach ($r['problems'] as $k => $p) {
                $rows[$i]['problems'][$k] = MyRepo::text($this->lang, $p);
            }
        }
        $notices = array();
        if ($missing = $this->repo->missingTvs()) {
            $notices[] = sprintf($this->lang['n_missing_tvs'], implode(', ', $missing));
        }
        $read = count(array_filter($rows, function ($r) { return $r['repo'] !== '' && !$r['skip']; }));
        if (!$this->repo->hasToken() && $read > 20) {
            $notices[] = $this->lang['n_token'];
        }
        $t = $this->repo->catalogTime();
        return array('rows' => $rows, 'notices' => $notices, 'url' => $this->repo->catalogUrl(),
            'updated' => $t ? $this->modx->toDateFormat($t) : '');
    }

    private function json(array $data)
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /** Tema del manager: cookie del pulsante (EVO_ da Evo 3.5, MODX_ prima), poi impostazione di sistema */
    private function theme()
    {
        $modes = array(1 => 'lightness', 2 => 'light', 3 => 'dark', 4 => 'darkness');
        foreach (array(isset($_COOKIE['EVO_themeMode']) ? $_COOKIE['EVO_themeMode'] : 0,
            isset($_COOKIE['MODX_themeMode']) ? $_COOKIE['MODX_themeMode'] : 0, $this->config('manager_theme_mode')) as $m) {
            if (isset($modes[(int)$m])) {
                return $modes[(int)$m];
            }
        }
        return '';
    }

    private function page($token)
    {
        $L = $this->lang;
        $h = function ($s) {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };
        $dir = dirname(__DIR__) . '/';
        $base = $this->config('site_url') . 'assets/modules/myrepo/';
        $theme = preg_replace('/[^A-Za-z0-9_-]/', '', $this->config('manager_theme')) ?: 'default';
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        // Evo 3.x: token CSRF del manager, richiesto con ogni POST (e dalla 3.5 anche nell'indirizzo del modulo)
        $csrf = defined('EVO_CORE_PATH') && function_exists('csrf_token') ? (string)csrf_token() : '';
        $boot = array(
            'url'   => 'index.php?a=112&id=' . $id . ($csrf !== '' ? '&_token=' . rawurlencode($csrf) : ''),
            'post'  => array_filter(array('myrepo_token' => $token, '_token' => $csrf)),
            'lang'  => $L,
        );
        $v = function ($f) use ($dir) {
            return MYREPO_VERSION . '-' . (int)@filemtime($dir . $f);
        };
        // colori e stili del tema del manager, come nelle altre pagine
        $evt = $this->modx->invokeEvent('OnManagerMainFrameHeaderHTMLBlock');
        $head = is_array($evt) ? implode("\n", $evt) : '';
        include $dir . 'template.php';
    }
}
