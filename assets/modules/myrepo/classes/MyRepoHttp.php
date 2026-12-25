<?php
/**
 * MyRepoHttp — richieste GET verso GitHub (cURL, con ripiego sugli stream di PHP).
 * Il token viene inviato solo all'API di GitHub. Derivato dal client HTTP di MyExtras.
 */
class MyRepoHttp
{
    const UA = 'EvoMyRepo/1.0 (+https://github.com/Nicola1971)';

    /** Host dell'API (modificabile solo per i test) */
    public static $apiHosts = array('api.github.com');

    public $code = 0;
    public $headers = array();
    /** Errore dell'ultima richiesta: array(chiave di lingua, parametri...) */
    public $error = array();

    private $token;
    private $ssl;

    public function __construct($token = '', $ssl = true)
    {
        $this->token = trim((string)$token);
        $this->ssl = (bool)$ssl;
    }

    public function hasToken()
    {
        return $this->token !== '';
    }

    /** Corpo della risposta se 2xx, altrimenti null (vedi $code ed $error) */
    public function get($url, $accept = 'application/vnd.github+json')
    {
        $this->code = 0;
        $this->headers = array();
        $this->error = array();
        $head = array('Accept: ' . $accept);
        $api = in_array(strtolower((string)parse_url($url, PHP_URL_HOST)), self::$apiHosts, true);
        if ($api) {
            $head[] = 'X-GitHub-Api-Version: 2022-11-28';
            if ($this->token !== '') {
                $head[] = 'Authorization: Bearer ' . $this->token;
            }
        }
        $body = function_exists('curl_init') ? $this->curl($url, $head) : $this->stream($url, $head);
        if ($body === null) {
            return null;
        }
        if ($this->code >= 200 && $this->code < 300) {
            return $body;
        }
        $h = $this->headers;
        $limited = ($this->code === 403 || $this->code === 429)
            && (isset($h['retry-after']) || (isset($h['x-ratelimit-remaining']) && $h['x-ratelimit-remaining'] === '0'));
        if ($api && $limited) {
            $wait = isset($h['retry-after']) ? (int)$h['retry-after']
                : (isset($h['x-ratelimit-reset']) ? (int)$h['x-ratelimit-reset'] - time() : 60);
            $this->error = array($this->hasToken() ? 'err_limit' : 'err_limit_token', max(1, (int)ceil($wait / 60)));
        } elseif ($this->code === 401) {
            $this->error = array('err_token_invalid');
        } elseif ($this->code === 404) {
            $this->error = array('err_not_found');
        } else {
            $this->error = array('err_http', $this->code);
        }
        return null;
    }

    public function getJson($url)
    {
        $body = $this->get($url);
        if ($body === null) {
            return null;
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            $this->error = array('err_answer');
            return null;
        }
        return $data;
    }

    private function curl($url, array $head)
    {
        $headers = array();
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_HTTPHEADER     => $head,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => $this->ssl,
            CURLOPT_SSL_VERIFYHOST => $this->ssl ? 2 : 0,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                if (($p = strpos($line, ':')) !== false) {
                    $headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }
                return strlen($line);
            },
        ));
        $body = curl_exec($ch);
        $this->code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->headers = $headers;
        if ($body === false) {
            $this->error = array('err_network', curl_error($ch));
            return null;
        }
        return (string)$body;
    }

    private function stream($url, array $head)
    {
        if (!ini_get('allow_url_fopen')) {
            $this->error = array('err_network', 'cURL / allow_url_fopen');
            return null;
        }
        $in = @fopen($url, 'rb', false, stream_context_create(array(
            'http' => array('header' => implode("\r\n", $head), 'user_agent' => self::UA, 'timeout' => 15,
                'max_redirects' => 5, 'ignore_errors' => true),
            'ssl'  => array('verify_peer' => $this->ssl, 'verify_peer_name' => $this->ssl),
        )));
        if (!$in) {
            $e = error_get_last();
            $this->error = array('err_network', $e ? $e['message'] : '?');
            return null;
        }
        $meta = stream_get_meta_data($in);
        foreach (isset($meta['wrapper_data']) ? (array)$meta['wrapper_data'] : array() as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $this->code = (int)$m[1];
                $this->headers = array();
            } elseif (($p = strpos($line, ':')) !== false) {
                $this->headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
            }
        }
        $body = stream_get_contents($in);
        fclose($in);
        return (string)$body;
    }
}
