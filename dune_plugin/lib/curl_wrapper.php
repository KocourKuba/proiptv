<?php
/**
 * The MIT License (MIT)
 *
 * @Author: sharky72 (https://github.com/KocourKuba)
 * Some code imported from various authors of dune plugins
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to
 * deal in the Software without restriction, including without limitation the
 * rights to use, copy, modify, merge, publish, distribute, sublicense
 * of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included
 * in all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL
 * THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING
 * FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER
 * DEALINGS IN THE SOFTWARE.
 */

require_once 'hd.php';
require_once 'sql_wrapper.php';

class Curl_Wrapper
{
    const CACHE_TAG_FILE = "etags.db";

    const RET_RAW = 0;
    const RET_ARRAY = 1;

    const USE_ETAG = 1;
    const CACHE_RESPONSE = 2;

    const UPLOAD = -1;
    const HEADERS_ONLY = 0;
    const GET_CONTENT = 1;
    const SAVE_FILE = 2;

    /**
     * @var int
     */
    private $connect_timeout = 30;

    /**
     * @var int
     */
    private $download_timeout = 90;

    /**
     * @var array
     */
    private $send_headers;

    /**
     * @var array
     */
    private $options;

    /**
     * @var array
     */
    private $post_data;

    /**
     * @var bool
     */
    private $is_post = false;

    /**
     * @var string
     */
    private $file_cache_time = 4;

    /**
     * @var string
     */
    private $file_cache_path;

    /**
     * Playlist of the requests, its user agent is set by Default_Dune_Plugin::reset_curl()
     *
     * @var string|null
     */
    private $playlist_id;

    /**
     * User agent of the playlist, empty - the plugin user agent
     *
     * @var string
     */
    private $user_agent = '';

    /**
     * @var int
     */
    private static $http_code = 0;

    /**
     * @var int
     */
    private static $error_no = 0;

    /**
     * @var string
     */
    private static $error_desc;

    /**
     * @var array|null
     */
    private static $http_response_headers = null;

    /**
     * body of the last response that failed with an http error, the error code of an api is there
     * @var string
     */
    private static $error_response = '';

    /**
     * @var Sql_Wrapper
     */
    private static $etag_db;

    /**
     * response cache file used by the last request, empty if the request was not cached
     * @var string
     */
    private static $last_cached_path = '';

    /**
     * the last request was answered from the response cache, nothing was sent
     * @var bool
     */
    private static $last_from_cache = false;

    /**
     * @param string $cache_subdir
     * @return void
     */
    protected function __construct($cache_subdir = 'common')
    {
        self::init_etag_db();
        $this->set_cache_path($cache_subdir);
        $this->reset();
    }

    /**
     * @param string $cache_subdir
     * @return Curl_Wrapper
     */
    public static function getInstance($cache_subdir = 'common')
    {
        return new self($cache_subdir);
    }

    /**
     * @param string $cache_subdir
     * @return void
     */
    public function set_cache_path($cache_subdir)
    {
        $this->file_cache_path = get_slash_trailed_path(get_data_path(CURL_CACHE_SUBDIR . '/' . $cache_subdir));
        create_path($this->file_cache_path);
    }

    /**
     * @param string|null $playlist_id
     * @return void
     */
    public function set_playlist_id($playlist_id)
    {
        $this->playlist_id = $playlist_id;
    }

    /**
     * @return string|null
     */
    public function get_playlist_id()
    {
        return $this->playlist_id;
    }

    /**
     * @param string $user_agent empty - the plugin user agent
     * @return void
     */
    public function set_user_agent($user_agent)
    {
        $this->user_agent = $user_agent;
    }

    /**
     * @return void
     */
    public function reset()
    {
        self::$http_response_headers = null;
        self::$error_no = 0;
        self::$error_desc = '';
        self::$error_response = '';
        self::$http_code = 0;
        self::$last_from_cache = false;
        $this->send_headers = array();
        $this->is_post = false;
        $this->post_data = null;
        $this->options = array();
    }

    /**
     * download file to selected path
     *
     * @param string $url
     * @param string $save_file path to file
     * @param int $cache_opts caching parameters, CACHE_RESPONSE has no effect here - the response cache stores bodies, not files
     * @return bool result of operation
     */
    public function download_file($url, $save_file, $cache_opts = 0)
    {
        hd_debug_print(null, true);

        return $this->exec_php_curl($url, $save_file, $cache_opts);
    }

    /**
     * download and decode return contents
     *
     * @param string $url
     * @param int $decode_opt
     * @param int $cache_opts options
     * @return bool|string|array|object content of the downloaded file or result of operation or decoded json response
     */
    public function download_content($url, $decode_opt = self::RET_RAW, $cache_opts = 0)
    {
        hd_debug_print(null, true);

        $res = $this->exec_php_curl($url, null, $cache_opts);

        if ($decode_opt === self::RET_RAW) {
            hd_debug_print('Returns RAW response', true);
            return $res;
        }

        if ($res === false) {
            return false;
        }

        $contents = json_decode($res, $decode_opt === self::RET_ARRAY);
        if (json_last_error() !== JSON_ERROR_NONE) {
            hd_debug_print('failed to decode json (error: ' . json_last_error() . ')');
            hd_debug_print("doc: $res", true);
            return false;
        }

        return $contents;
    }

    /**
     * @param string $header
     * @return string
     */
    public static function get_response_header($header)
    {
        return safe_get_value(self::$http_response_headers, $header, '');
    }

    /**
     * @param bool $value
     * @return void
     */
    public function set_post($value = true)
    {
        $this->is_post = $value;
    }

    /**
     * @param array $headers
     * @return void
     */
    public function set_send_headers($headers)
    {
        $this->send_headers = $headers;
    }

    /**
     * @param array $opts
     * @return void
     */
    public function set_options($opts)
    {
        $this->options = $opts;
    }

    /**
     * @param array $data
     * @param bool $is_post
     * @return void
     */
    public function set_post_data($data, $is_post = true)
    {
        $this->is_post = $is_post;
        $this->post_data = $data;
    }

    /**
     * @return array
     */
    public static function get_response_headers()
    {
        return empty(self::$http_response_headers) ? array() : self::$http_response_headers;
    }

    /**
     * @return string
     */
    public static function get_raw_response_headers()
    {
        $headers = array();
        foreach (self::get_response_headers() as $key => $header) {
            $headers[] = "$key: $header";
        }

        return empty($headers) ? '' : implode(PHP_EOL, $headers);
    }

    /**
     * @param int $timeout
     * @return void
     */
    public function set_connect_timeout($timeout)
    {
        $this->connect_timeout = $timeout;
    }

    /**
     * @param int $timeout
     * @return void
     */
    public function set_download_timeout($timeout)
    {
        $this->download_timeout = $timeout;
    }

    /**
     * @param int $time in hours
     * @return void
     */
    public function set_file_cache_time($time)
    {
        $this->file_cache_time = $time;
    }

    /**
     * @return int
     */
    public static function get_http_code()
    {
        return self::$http_code;
    }

    /**
     * Body of the last response that failed with an http error (4xx, 5xx), empty otherwise
     *
     * @return string
     */
    public static function get_error_response()
    {
        return self::$error_response;
    }

    /**
     * @return int
     */
    public static function get_error_no()
    {
        return self::$error_no;
    }

    /**
     * @return string
     */
    public static function get_error_desc()
    {
        return self::$error_desc;
    }

    /**
     * Why the last request failed, for a message to the user: the curl error when the transfer
     * itself failed, otherwise the HTTP code (curl errno is 0 for a 404 or 421). A request that got
     * a good answer was rejected by the plugin (postExecAction(), the file is not written), a request
     * without an HTTP code did not run at all (no API command): neither is an HTTP error. A response
     * from the response cache has no HTTP code either, it was rejected by the plugin
     *
     * @return string
     */
    public static function get_error_summary()
    {
        if (self::$error_no !== 0) {
            return 'Error code: ' . self::$error_no . "\n" . self::$error_desc;
        }

        $http_code = (int)self::$http_code;
        if ($http_code >= 400) {
            return 'HTTP error: ' . http_status_code_with_text($http_code);
        }

        if (self::$last_from_cache) {
            return 'The cached server response is not accepted';
        }

        if ($http_code === 0) {
            return 'The request was not sent';
        }

        return 'The server response is not accepted (HTTP ' . http_status_code_with_text($http_code) . ')';
    }

    /**
     * @param bool $all
     * @return void
     */
    public function clear_cache($all = false)
    {
        if ($all) {
            $path = get_slash_trailed_path(get_data_path(CURL_CACHE_SUBDIR));
            // the etag db lives inside this path, an open handle would keep writing
            // to the deleted file after the wipe
            if (self::$etag_db !== null) {
                self::$etag_db->close();
                self::$etag_db = null;
            }
        } else {
            $path = $this->file_cache_path;
        }

        delete_directory($path);
        create_path($path);
        // no-op unless the handle was dropped above
        self::init_etag_db();

        hd_debug_print("Clear query cache: $path");
    }

    /////////////////////////////////////////////////////////////
    /// static functions

    /**
     * Removes the cached response of the last request, for a body that turned out to be
     * an error the caller does not want to get back from the cache
     *
     * @return void
     */
    public static function drop_last_cached_response()
    {
        if (!empty(self::$last_cached_path)) {
            hd_debug_print("Drop cached response: " . self::$last_cached_path, true);
            safe_unlink(self::$last_cached_path);
            self::$last_cached_path = '';
        }
    }

    /**
     * @return void
     */
    public static function init_etag_db()
    {
        if (self::$etag_db === null) {
            create_path(get_data_path(CURL_CACHE_SUBDIR));
            $db_path = get_data_path(CURL_CACHE_SUBDIR . '/' . self::CACHE_TAG_FILE);
            self::$etag_db = new Sql_Wrapper($db_path, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE, 'WAL');
            // the plugin and the background xmltv indexers (one per source, running in parallel)
            // write ETags into this file at the same time; without a busy timeout a concurrent
            // write fails at once and the ETag is lost, which re-downloads the source next time
            self::$etag_db->set_busy_timeout(3000);
            self::$etag_db->exec('CREATE TABLE IF NOT EXISTS etags (hash TEXT PRIMARY KEY, etag TEXT);');
            $old_etags = get_data_path('etag_cache.dat');
            if (file_exists($old_etags)) {
                unlink($old_etags);
            }
        }
    }

    /**
     * @param string $url
     * @return string
     */
    public static function get_url_hash($url)
    {
        return hash('md5', $url);
    }

    /**
     * @param string $url
     * @param bool $by_hash
     * @return string
     */
    public static function get_cached_etag($url, $by_hash = false)
    {
        self::init_etag_db();
        $hash = $by_hash ? $url : self::get_url_hash($url);
        if (empty($hash)) {
            return '';
        }
        return self::$etag_db->query_value(sprintf('SELECT etag from etags WHERE hash=%s;', Sql_Wrapper::sql_quote($hash)));
    }

    /**
     * @param string $url
     * @param string $etag
     * @return void
     */
    public static function set_cached_etag($url, $etag)
    {
        self::init_etag_db();
        if (!empty($url) && !empty($etag)) {
            $query = sprintf('INSERT OR REPLACE INTO etags (hash, etag) VALUES(%s, %s);',
                Sql_Wrapper::sql_quote(self::get_url_hash($url)), Sql_Wrapper::sql_quote($etag));
            self::$etag_db->exec($query);
        }
    }

    /**
     * @param string $url
     * @param bool $by_hash
     * @return void
     */
    public static function clear_cached_etag($url, $by_hash = false)
    {
        self::init_etag_db();
        if (!empty($url)) {
            $hash = $by_hash ? $url : self::get_url_hash($url);
            $query = sprintf('DELETE FROM etags WHERE hash=%s;', Sql_Wrapper::sql_quote($hash));
            self::$etag_db->exec($query);
        }
    }

    /**
     * @param resource $curl
     * @param string $header
     * @return int
     * @noinspection PhpUnusedParameterInspection
     */
    public static function http_header_function($curl, $header)
    {
        $len = strlen($header);
        $header = explode(':', $header, 2);
        if (count($header) == 2) {
            $key = strtolower(trim($header[0]));
            self::$http_response_headers[$key] = trim($header[1]);
        }
        return $len;
    }

    /////////////////////////////////////////////////////////////
    /// private functions

    /**
     * if $save_file == null return content of request
     * if $save_file == false return only result of request i.e. make HEAD request
     * return false in case of error
     *
     * @param string $url
     * @param string|null|bool $save_file
     * @param int $cache_opts
     * @return bool|string
     */
    private function exec_php_curl($url, $save_file, $cache_opts = 0)
    {
        if ($save_file === false) {
            hd_debug_print('exec_php_curl: request only headers', true);
        }

        self::$http_code = 0;
        self::$error_no = 0;
        self::$error_desc = '';
        self::$error_response = '';
        self::$http_response_headers = null;
        self::$last_from_cache = false;

        $opts[CURLOPT_URL] = $url;
        $opts[CURLOPT_SSL_VERIFYPEER] = 0;
        $opts[CURLOPT_SSL_VERIFYHOST] = 0;
        $opts[CURLOPT_CONNECTTIMEOUT] = $this->connect_timeout;
        $opts[CURLOPT_TIMEOUT] = $this->download_timeout;
        $opts[CURLOPT_RETURNTRANSFER] = 1;
        $opts[CURLOPT_FOLLOWLOCATION] = 1;
        $opts[CURLOPT_MAXREDIRS] = 5;
        $opts[CURLOPT_FILETIME] = 1;
        $opts[CURLOPT_USERAGENT] = empty($this->user_agent) ? HD::get_dune_user_agent() : $this->user_agent;
        $opts[CURLOPT_HEADERFUNCTION] = 'Curl_Wrapper::http_header_function';
        $opts[CURLOPT_ENCODING] = "";

        if (!empty($this->options)) {
            $opts = safe_merge_array($opts, $this->options);
        }

        if (isset($opts[CURLOPT_INFILE]) || isset($opts[CURLOPT_INFILESIZE])) {
            $opts[CURLOPT_PUT] = 1;
            $mode = self::UPLOAD;
        } else if ($save_file === false) {
            $opts[CURLOPT_NOBODY] = 1;
            $mode = self::HEADERS_ONLY;
        } else if ($save_file !== null){
            hd_debug_print("Save to file: '$save_file'", true);
            $mode = self::SAVE_FILE;
        } else {
            $mode = self::GET_CONTENT;
        }

        $opts[CURLOPT_HTTPHEADER][] = "Accept: */*";
        $opts[CURLOPT_HTTPHEADER][] = "Pragma: no-cache";
        $parsed_url = parse_url($url);
        if (isset($parsed_url['host'])) {
            // a non-default port is part of Host, virtual hosts and redirects are built from it
            $port = isset($parsed_url['port']) ? ":{$parsed_url['port']}" : '';
            $opts[CURLOPT_HTTPHEADER][] = "Host: {$parsed_url['host']}$port";
        }

        if (!empty($this->send_headers)) {
            foreach ($this->send_headers as $send_header) {
                $parts = explode(':', $send_header, 2);
                $name = strtolower(trim($parts[0]));
                foreach ($opts[CURLOPT_HTTPHEADER] as $idx => $exist_header) {
                    $exist_parts = explode(':', $exist_header, 2);
                    if (strtolower(trim($exist_parts[0])) === $name) {
                        unset($opts[CURLOPT_HTTPHEADER][$idx]);
                    }
                }
                $opts[CURLOPT_HTTPHEADER][] = $send_header;
            }
            $opts[CURLOPT_HTTPHEADER] = array_values($opts[CURLOPT_HTTPHEADER]);
        }

        if (!empty($this->post_data)) {
            if (in_array(CONTENT_TYPE_JSON, $opts[CURLOPT_HTTPHEADER])) {
                $opts[CURLOPT_POSTFIELDS] = json_format_unescaped($this->post_data);
            } else {
                $opts[CURLOPT_POSTFIELDS] = http_build_query($this->post_data);
            }
            $opts[CURLOPT_HTTPHEADER][] = "Content-Length: " . strlen($opts[CURLOPT_POSTFIELDS]);
        }

        if ($this->is_post) {
            $opts[CURLOPT_POST] = $this->is_post;
        } else if (empty($opts[CURLOPT_NOBODY]) && empty($opts[CURLOPT_PUT])) {
            $opts[CURLOPT_CUSTOMREQUEST] = "GET";
        }

        if (isset($opts[CURLOPT_POSTFIELDS])) {
            $hash = hash('md5', $url . $opts[CURLOPT_POSTFIELDS]);
        } else {
            $hash = hash('md5', $url);
        }

        $cached_path = $this->file_cache_path . $hash;
        self::$last_cached_path = '';
        // the response cache holds bodies, it is meaningless for a file download or a HEAD
        if (($cache_opts & self::CACHE_RESPONSE) && $mode === self::GET_CONTENT) {
            hd_debug_print("cache opts: Use cache response. Cache time: {$this->file_cache_time}h", true);
            if (file_exists($cached_path)) {
                $now = time();
                $mtime = filemtime($cached_path);
                $cache_expired_in = $mtime + $this->file_cache_time * 3600;
                hd_debug_print('Cache expiration time: ' . format_datetime('Y-m-d H:i', $cache_expired_in), true);
                if ($now < $cache_expired_in) {
                    hd_debug_print("Response read from cache $cached_path", true);
                    self::$last_cached_path = $cached_path;
                    self::$last_from_cache = true;
                    return file_get_contents($cached_path);
                }
                hd_debug_print("Cache expired: $cached_path", true);
                if (!($cache_opts & self::USE_ETAG)) {
                    // if etag not used - remove cached copy
                    unlink($cached_path);
                }
            }
        }

        $etag = '';
        if ($cache_opts & self::USE_ETAG) {
            hd_debug_print('cache opts: Use ETag capability', true);
            // a conditional request is only safe when a copy exists to fall back on when
            // the server answers 304 - the response cache for GET_CONTENT, the destination
            // for SAVE_FILE, while a HEAD wants no body at all
            if ($mode === self::GET_CONTENT) {
                $have_copy = file_exists($cached_path);
            } else if ($mode === self::SAVE_FILE) {
                $have_copy = file_exists($save_file);
            } else {
                $have_copy = true;
            }

            if (!$have_copy) {
                hd_debug_print('Cached copy not exist!', true);
            } else {
                $etag = self::get_cached_etag($url);
                if (!empty($etag)) {
                    $opts[CURLOPT_HTTPHEADER][] = "If-None-Match: $etag";
                }
            }
        }

        if ($mode === self::SAVE_FILE) {
            $tmp_file = tempnam(pathinfo($save_file, PATHINFO_DIRNAME), hash('crc32', $url) . "_curl_");
            $fp = ($tmp_file === false) ? false : fopen($tmp_file, "w+");
            if ($fp === false) {
                hd_debug_print("Unable to open temp file: $tmp_file!");
                return false;
            }
            $opts[CURLOPT_FILE] = $fp;
        } else {
            $fp = null;
            $tmp_file = '';
        }

        $ch = curl_init();

        foreach ($opts as $k => $v) {
            if (LogSeverity::$is_debug) {
                if (is_bool($v)) {
                    hd_debug_print(curlopt_to_string($k) . " = " . var_export($v, true));
                } else if (is_array($v)) {
                    hd_debug_print(curlopt_to_string($k) . " = " . json_format_unescaped($v));
                } else {
                    hd_debug_print(curlopt_to_string($k) . " = $v");
                }
            }
            curl_setopt($ch, $k, $v);
        }

        $start_tm = microtime(true);
        $content = curl_exec($ch);
        $execution_tm = microtime(true) - $start_tm;
        self::$error_no = curl_errno($ch);
        self::$error_desc = curl_error($ch);
        self::$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($mode === self::SAVE_FILE) {
            fclose($fp);
        }

        if (!empty(self::$http_response_headers) && LogSeverity::$is_debug) {
            hd_debug_print('---------  Response headers start ---------');
            foreach (self::$http_response_headers as $key => $header) {
                hd_debug_print("$key: $header");
            }
            hd_debug_print('---------   Response headers end  ---------');
        }

        // checked first: a transport failure (timeout, dns, tls) leaves http code 0,
        // and only the curl error tells why the request failed
        if (self::$error_no !== 0) {
            hd_debug_print(sprintf('CURL errno: %s (%s); HTTP error: %s; time: %.3fs',
                self::$error_no, self::$error_desc, http_status_code_with_text(self::$http_code), $execution_tm));
            safe_unlink($tmp_file);
            return false;
        }

        if (self::$http_code < 200 || (self::$http_code >= 300 && self::$http_code != 301 && self::$http_code != 304)) {
            hd_debug_print('HTTP request failed (' . http_status_code_with_text(self::$http_code) . ')');
            hd_debug_print('HTTP response: ' . $content);
            self::$error_response = is_string($content) ? $content : '';
            safe_unlink($tmp_file);
            return false;
        }

        hd_debug_print(sprintf('HTTP code: %d time: %.3fs', self::$http_code, $execution_tm), true);

        if ($mode === self::SAVE_FILE && file_exists($tmp_file)) {
            if (filesize($tmp_file) > 0) {
                move_file($tmp_file, $save_file);
            } else {
                unlink($tmp_file);
                // 304 keeps the saved file as it is. An empty 200 is not a new file: reporting success would let
                // the caller use the old file as just downloaded
                if (self::$http_code !== 304) {
                    clearstatcache();
                    hd_debug_print("Empty response, $save_file is not updated");
                    return false;
                }
            }
            clearstatcache();
        }

        if ($cache_opts & self::USE_ETAG) {
            $new_etag = self::get_response_header('etag');
            // 304 is not required to repeat the ETag, so the code decides, not the header
            if (self::$http_code === 304 || (!empty($new_etag) && $new_etag === $etag)) {
                if ($mode === self::GET_CONTENT) {
                    if (!file_exists($cached_path)) {
                        hd_debug_print("Not modified, but cached copy not exist: $cached_path");
                        return false;
                    }
                    hd_debug_print("Not modified. Response read from cache: $cached_path", true);
                    $content = file_get_contents($cached_path);
                }
            } else if (!empty($new_etag)) {
                hd_debug_print("Save new ETag ($new_etag) for: $url", true);
                self::set_cached_etag($url, $new_etag);
            }
        }

        if (($cache_opts & self::CACHE_RESPONSE) && $mode === self::GET_CONTENT && !empty($content)) {
            hd_debug_print("Save response to $cached_path", true);
            file_put_contents($cached_path, $content);
            self::$last_cached_path = $cached_path;
        }

        if ($mode === self::HEADERS_ONLY) {
            return true;
        }

        if ($mode === self::GET_CONTENT) {
            hd_debug_print(sprintf('Content size: %d', strlen($content)), true);
            return $content;
        }

        if ($mode === self::SAVE_FILE) {
            if (!file_exists($save_file)) {
                hd_debug_print("Download file '$save_file' not exist!");
                return false;
            }

            hd_debug_print(sprintf('File size: %d bytes', filesize($save_file)), true);
        }

        if ($mode === self::UPLOAD) {
            hd_debug_print('Upload done', true);
        }

        return true;
    }
}
