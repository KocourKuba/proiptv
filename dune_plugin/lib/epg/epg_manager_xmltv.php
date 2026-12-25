<?php
/**
 * The MIT License (MIT)
 *
 * @Author: sharky72 (https://github.com/KocourKuba)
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

require_once 'starnet_epfs_handler.php';
require_once 'lib/tr.php';
require_once 'lib/hd.php';
require_once 'lib/hashed_array.php';
require_once 'lib/curl_wrapper.php';
require_once 'lib/sql_wrapper.php';
require_once 'lib/perf_collector.php';
require_once 'lib/dune_last_error.php';
require_once 'lib/epg/ext_epg_program.php';

class Epg_Manager_Xmltv
{
    const TABLE_PICONS = 'epg_picons';
    const TABLE_CHANNELS = 'epg_channels';
    const TABLE_ENTRIES = 'epg_entries';
    const TABLE_STAT = 'epg_stat';
    const CREATE_STAT_TABLE = 'CREATE TABLE IF NOT EXISTS epg_stat (name TEXT PRIMARY KEY, value REAL);';

    /**
     * Done marker of the background indexing in the plugin temp dir, see notify_indexing_done()
     */
    const INDEXING_DONE_FILE = 'xmltv_indexing_done';

    /**
     * Marker of the update flag asked by the background indexing, see take_epfs_flag_pending()
     */
    const EPFS_FLAG_PENDING_FILE = 'xmltv_indexing_flag_pending';

    /**
     * How long the shell may answer the update flag, seconds (DUNE8K r25: 2 - 15 s)
     */
    const EPFS_FLAG_PENDING_TIMEOUT = 60;

    /**
     * The shell runs the update_action of the manifest when this file appears in the plugin temp dir
     */
    const EPFS_UPDATE_FLAG = 'update_epfs_if_needed_flag';

    /**
     * Native command line indexer in bin/ (built by arm_indexer/build.ps1), the only XMLTV indexer
     */
    const INDEX_HELPER = 'xmltv_indexer';

    /**
     * Cache time in days used in XMLTV_CACHE_AUTO mode when the server does not provide an ETag
     */
    const AUTO_CACHE_FALLBACK_DAYS = 1;

    protected static $index_flags = array(INDEXING_DOWNLOAD, INDEXING_CHANNELS, INDEXING_ENTRIES);

    /**
     * path where cache is stored
     * @var string
     */
    protected static $cache_dir;

    /**
     * @var Sql_Wrapper[]
     */
    protected static $epg_db = array();

    /**
     * inode of the file each cached wrapper was opened on
     * @var int[]
     */
    protected static $epg_db_inode = array();

    /**
     * @var Hashed_Array
     */
    protected static $xmltv_sources;

    /**
     * @var int
     */
    protected static $flags = 0;

    /**
     * @var bool
     */
    protected static $ext_epg_enabled;

    /**
     * @var array
     */
    protected static $delayed_epg = array();

    /**
     * Why can_use_helper() said no, empty when the native indexer can be started
     * @var string
     */
    protected static $helper_skip_reason = '';

    /**
     * @param Hashed_Array<string, array> $sources
     * @return void
     */
    public static function update_active_sources($sources)
    {
        self::$xmltv_sources = $sources;
    }

    /**
     * returns list of requested epg when indexing in process
     *
     * @return array
     */
    public static function get_delayed_epg()
    {
        return self::$delayed_epg;
    }

    /**
     * clear all delayed epg
     *
     * @return void
     */
    public static function clear_delayed_epg()
    {
        self::$delayed_epg = array();
    }

    /**
     * Load epg for specified day
     *
     * @param array $channel_row
     * @param int $day_start_ts timestamp for day start in local time
     * @param string $found_in source where epg is found
     * @return array of entries started from day start for entire day
     */
    public function get_day_epg_items($channel_row, $day_start_ts, &$found_in)
    {
        $day_epg = array();
        $channel_id = safe_get_value($channel_row, COLUMN_CHANNEL_ID);
        if (empty($channel_id)) {
            return array();
        }

        $day_end_ts = $day_start_ts + 86400;

        $error_message = '';
        if (self::$xmltv_sources->is_empty()) {
            $error_message = TR::load('epg_no_sources_desc');
        }

        $day_items = array();
        $has_locks = false;
        foreach (self::$xmltv_sources as $key => $params) {
            hd_debug_print("Looking in XMLTV source: {$params[PARAM_URI]} ({$params[PARAM_HASH]})");
            // the download replaces the file and the indexer rebuilds the tables load_program_index() needs
            if (self::is_index_locked($key, INDEXING_DOWNLOAD | INDEXING_CHANNELS | INDEXING_ENTRIES)) {
                hd_debug_print("EPG {$params[PARAM_URI]} still indexing, append to delayed queue channel id: $channel_id");
                self::$delayed_epg[] = $channel_id;
                $has_locks = true;
                continue;
            }

            // filter out epg only for selected day
            if (LogSeverity::$is_debug) {
                $date_start_l = format_datetime('Y-m-d H:i', $day_start_ts);
                $date_end_l = format_datetime('Y-m-d H:i', $day_end_ts);
                hd_debug_print("Fetch entries for from: $date_start_l ($day_start_ts) to: $date_end_l ($day_end_ts)");
            }

            try {
                $first_in_range = PHP_INT_MAX - 1;
                $last_in_range = 0;

                $positions = self::load_program_index($params, $channel_row);
                if (!empty($positions)) {
                    $cached_file = self::$cache_dir . $params[PARAM_HASH] . ".xmltv";
                    if (!file_exists($cached_file)) {
                        throw new Exception("get_day_epg_items: cache file $cached_file not exist");
                    }

                    $update_ext_epg = function ($tag_name, $node_name, $tag, &$item) {
                        $value = Epg_Manager_Xmltv::get_node_value($tag, $node_name);
                        if (!empty($value)) {
                            if (isset($item[$tag_name])) {
                                $item[$tag_name] .= ',' . $value;
                            } else {
                                $item[$tag_name] = $value;
                            }
                        }
                    };

                    $collect_ext_epg = function ($tag_name, $node_name, $tag, &$item) {
                        $value = Epg_Manager_Xmltv::get_node_values($tag, $node_name);
                        if (!empty($value)) {
                            if (isset($item[$tag_name])) {
                                $item[$tag_name] = array_merge($item[$tag_name], $value);
                            } else {
                                $item[$tag_name] = $value;
                            }
                        }
                    };

                    $handle = fopen($cached_file, 'rb');
                    if (!$handle) {
                        throw new Exception("Unable to open: cached file $cached_file");
                    }

                    $found_id = null;
                    $has_open_end = false;
                    foreach ($positions as $pos) {
                        // the day is taken from all blocks of the first channel id that has it,
                        // other ids are alternative EPGs of the same channel and are not mixed in
                        if ($found_id !== null && $pos[COLUMN_CHANNEL_ID] !== $found_id) break;

                        // offsets past PHP_INT_MAX come back from sqlite as strings, so the
                        // arithmetic is done in float to keep them intact
                        $length = (float)$pos['end'] - (float)$pos['start'];
                        if ($length <= 0) continue;

                        $block = self::read_cached_range($handle, $cached_file, $pos['start'], $length);
                        if ($block === false) continue;

                        $xml_str = "<tv>" . $block . "</tv>";

                        $xml_node = new DOMDocument();
                        if ($xml_node->loadXML($xml_str, LIBXML_NOWARNING | LIBXML_NOERROR) === false) {
                            foreach (libxml_get_errors() as $error) {
                                display_xml_error($error, $xml_str);
                            }
                            libxml_clear_errors();
                            continue;
                        }

                        foreach ($xml_node->getElementsByTagName('programme') as $tag) {
                            $program_start = strtotime($tag->getAttribute('start'));
                            if ($program_start === false) continue;

                            // 'stop' is optional in XMLTV: the end is set from the next programme below
                            $program_end = strtotime($tag->getAttribute('stop'));
                            if ($program_end === false) {
                                $program_end = null;
                                $has_open_end = true;
                            }
                            $first_in_range = min($program_start, $first_in_range);
                            $last_in_range = max(is_null($program_end) ? $program_start : $program_end, $last_in_range);

                            if ($program_start < $day_start_ts
                                && (is_null($program_end) ? $program_start + 86400 : $program_end) < $day_start_ts) continue;
                            if ($program_start >= $day_end_ts) break;

                            $desc = unescape_entity_string(self::get_node_value($tag, 'desc'));
                            $icon = self::get_node_attribute($tag, 'icon', 'src');
                            $epg_items = array();
                            $epg_items[PluginTvEpgProgram::end_tm_sec] = $program_end;
                            $epg_items[PluginTvEpgProgram::name] = self::get_node_value($tag, 'title');
                            $epg_items[PluginTvEpgProgram::description] = $desc;
                            if (!empty($icon)) {
                                $epg_items[PluginTvEpgProgram::icon_url] = $icon;
                            }

                            $update_ext_epg(PluginTvExtEpgProgram::sub_title, 'sub-title', $tag, $epg_items);
                            $update_ext_epg(PluginTvExtEpgProgram::main_category, 'category', $tag, $epg_items);
                            $update_ext_epg(PluginTvExtEpgProgram::year, 'date', $tag, $epg_items);
                            $update_ext_epg(PluginTvExtEpgProgram::country, 'country', $tag, $epg_items);

                            $collect_ext_epg(PluginTvExtEpgProgram::icons, 'image', $tag, $epg_items);
                            foreach ($tag->getElementsByTagName('credits') as $sub_tag) {
                                $collect_ext_epg(PluginTvExtEpgProgram::director, 'director', $sub_tag, $epg_items);
                                $collect_ext_epg(PluginTvExtEpgProgram::producer, 'producer', $sub_tag, $epg_items);
                                $collect_ext_epg(PluginTvExtEpgProgram::actor, 'actor', $sub_tag, $epg_items);
                                $collect_ext_epg(PluginTvExtEpgProgram::presenter, 'presenter', $sub_tag, $epg_items);
                                $collect_ext_epg(PluginTvExtEpgProgram::writer, 'writer', $sub_tag, $epg_items);
                                $collect_ext_epg(PluginTvExtEpgProgram::editor, 'editor', $sub_tag, $epg_items);
                                $collect_ext_epg(PluginTvExtEpgProgram::composer, 'composer', $sub_tag, $epg_items);
                            }

                            if (!empty($epg_items)) {
                                $day_items[$program_start] = $epg_items;
                            }
                        }

                        if ($found_id === null && !empty($day_items)) {
                            $found_id = $pos[COLUMN_CHANNEL_ID];
                        }
                    }

                    fclose($handle);

                    if ($has_open_end) {
                        $day_items = self::close_open_ends($day_items, $day_start_ts);
                    }
                }

                if (!empty($day_items) && ($day_start_ts > $last_in_range || $day_end_ts < $first_in_range)) {
                    $first = format_datetime('Y-m-d H:i', $first_in_range);
                    $last = format_datetime('Y-m-d H:i', $last_in_range);
                    $error_message = "Selected time is out of range. Available EPG time range: $first ($first_in_range) - $last ($last_in_range)";
                    hd_debug_print($error_message);
                    $day_items = array();
                    continue;
                }
                if (!empty($day_items)) {
                    $found_in = "[XMLTV] - '{$params[PARAM_NAME]}'";
                    break;
                }
            } catch (Exception $ex) {
                $error_message = $ex->getMessage();
                print_backtrace_exception($ex);
                $day_items = array();
            }
        }

        self::$delayed_epg = array_unique(self::$delayed_epg);

        ksort($day_items);

        if (empty($day_items)) {
            if ($has_locks && !empty(self::$delayed_epg)) {
                hd_debug_print('Delayed epg: ' . json_format_unescaped(self::$delayed_epg), true);
                $day_items = array($day_start_ts => array(
                    PluginTvEpgProgram::end_tm_sec => $day_end_ts,
                    PluginTvEpgProgram::name => TR::load('epg_not_ready'),
                    PluginTvEpgProgram::description => TR::load('epg_not_ready_desc'))
                );
            } else if (empty($error_message)) {
                $day_epg['error'] = TR::load('epg_not_exist');
            } else {
                $day_epg['error'] = $error_message;
            }
        }

        $day_epg[PARAM_ITEMS] = $day_items;

        return $day_epg;
    }

    ///////////////////////////////////////////////////////////////////////////////
    /// public static methods

    /**
     * @return Hashed_Array<string, array>
     */
    public static function get_sources()
    {
        return self::$xmltv_sources;
    }

    /**
     * Set active sources (Hashed_Array of url params)
     *
     * @param Hashed_Array<string, array> $sources
     * @return void
     */
    public static function set_xmltv_sources($sources)
    {
        if ($sources->is_empty()) {
            hd_debug_print('No XMLTV source selected');
        } else {
            hd_debug_print("XMLTV sources selected: $sources");
        }

        self::$xmltv_sources = $sources;
    }

    /**
     * Get picon for channel
     *
     * @param string $db_name
     * @param string $placeHolders
     * @return string|false
     */
    public static function get_picon($db_name, $placeHolders)
    {
        if (self::is_index_locked($db_name, INDEXING_DOWNLOAD | INDEXING_CHANNELS)) {
            return false;
        }

        if (!Epg_Manager_Xmltv::is_all_indexes_valid($db_name, array(self::TABLE_CHANNELS))) {
            return false;
        }

        $ch_table_name = self::TABLE_CHANNELS;
        $picons_table_name = self::TABLE_PICONS;

        $query = sprintf('SELECT DISTINCT %s FROM %s INNER JOIN %s ON %s.%s=%s.%s WHERE %s IN (%s);', COLUMN_PICON_URL,
            $picons_table_name, $ch_table_name, $picons_table_name, COLUMN_PICON_HASH, $ch_table_name, COLUMN_PICON_HASH, COLUMN_ALIAS, $placeHolders);

        $db = self::open_sqlite_db($db_name, true);
        if ($db === false) {
            return false;
        }

        return $db->query_value($query);
    }

    /**
     * Function to parse xmltv source in separate process
     * Only one XMLTV source must be sent via config
     * Plugin not available at this time!
     *
     * @param string $config_file
     * @return void
     */
    public static function index_by_config($config_file)
    {
        global $LOG_FILE;

        try {
            if (!file_exists($config_file)) {
                Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, "Config file for indexing not exist");
                throw new Exception('Config file for indexing not exist');
            }

            $config = parse_json_file($config_file);
            if (!LogSeverity::$is_debug) {
                safe_unlink($config_file);
            }
            if ($config === false) {
                Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, "Invalid config file for indexing");
                throw new Exception('Invalid config file for indexing');
            }

            if (empty($config[PARAM_XMLTV])) {
                throw new Exception('Empty XMLTV config for indexing');
            }

            $LOG_FILE = get_temp_path("{$config[PARAM_XMLTV][PARAM_HASH]}_indexing.log");
            if (!LogSeverity::$is_debug) {
                safe_unlink($LOG_FILE);
            }

            set_debug_log($config[PARAM_COOKIE_ENABLE_DEBUG]);

            self::set_cache_dir($config[PARAM_CACHE_DIR]);

            hd_print('Script config');
            hd_print('Log:         ' . $LOG_FILE);
            hd_print('Cache dir:   ' . self::$cache_dir);
            hd_print('Index flag:  ' . $config[PARAM_INDEXING_FLAG]);
            hd_print('XMLTV param: ' . json_format_unescaped($config[PARAM_XMLTV]));
            hd_print('PHP_PATH:    ' . get_include_path());

            self::reindex_xmltv($config[PARAM_XMLTV], $config[PARAM_INDEXING_FLAG]);
        } catch (Exception $ex) {
            hd_debug_print($ex);
            Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, $ex->getMessage());
        }

        self::notify_indexing_done(isset($config[PARAM_XMLTV][PARAM_HASH]) ? $config[PARAM_XMLTV][PARAM_HASH] : '');
    }

    /**
     * Tell the plugin that indexing of a source is finished. Called by the background indexing script.
     *
     * The hash goes to the done marker, then the script asks the shell for the update_action of the manifest
     * (embeddable_plugin_folders) by update_epfs_if_needed_flag: the shell takes the flag within ~1 s on the main
     * screen and in the plugin folders and runs the action the plugin returns (Starnet_Entry_Handler
     * ACTION_UPDATE_EPFS -> get_indexing_done_actions()). It does so only for the plugin of the TV section and
     * not in playback (the flag waits for the playback end): the TV screens and the playback take the marker
     * by their timers while a source is indexed (Default_Dune_Plugin::is_indexing_poll_needed()). Not asked
     * when the plugin is not shown: the marker waits for the next call (DUNE8K r25, Whale TV r25 2026-11-30)
     *
     * @param string $hash empty if the config could not be read: the plugin imports its selected sources then
     * @return void
     */
    protected static function notify_indexing_done($hash)
    {
        file_put_contents(get_temp_path(self::INDEXING_DONE_FILE), $hash . PHP_EOL, FILE_APPEND | LOCK_EX);

        if (!self::is_plugin_shown()) {
            hd_print('Plugin not active. Do not notify them');
            return;
        }

        // the shell runs update actions only for the plugin of the TV section (epf_mapping.txt), the flag of
        // another plugin is ignored (Whale TV r25 2026-11-30): the TV screens take the marker by their timers then
        if (Starnet_Epfs_Handler::get_current_epfs_plugin() !== get_plugin_name()) {
            hd_print('Not the TV section plugin, the screens take the done marker');
            return;
        }

        hd_print('Ask the shell to call the plugin');
        file_put_contents(get_temp_path(self::EPFS_FLAG_PENDING_FILE), '');
        if (file_put_contents(get_temp_path(self::EPFS_UPDATE_FLAG), time() + 1) === false) {
            hd_print('Failed to write ' . self::EPFS_UPDATE_FLAG);
        }
    }

    /**
     * Whether the background indexing has asked the shell for an update_epfs call a short time ago (see
     * notify_indexing_done()). The marker is taken once: only the update_epfs call that follows the flag is told
     * apart, a screen timer often takes the done marker before the shell comes with the flag (DUNE8K r25: 2 - 15 s
     * late). A marker older than EPFS_FLAG_PENDING_TIMEOUT is dropped: the epfs are updated as usual then
     *
     * @return bool
     */
    public static function take_epfs_flag_pending()
    {
        $path = get_temp_path(self::EPFS_FLAG_PENDING_FILE);
        if (!is_file($path)) {
            return false;
        }

        $mtime = filemtime($path);
        safe_unlink($path);
        return $mtime !== false && time() - $mtime < self::EPFS_FLAG_PENDING_TIMEOUT;
    }

    /**
     * Take the hashes of the sources whose indexing finished since the last call (see notify_indexing_done())
     *
     * @return array|null null if nothing finished, empty array if a run without a source config finished
     *                    (all selected sources are imported then)
     */
    public static function take_indexing_done()
    {
        $path = get_temp_path(self::INDEXING_DONE_FILE);
        $taken = "$path.taken";
        // polled by the timers: no warning when there is nothing (PHP does not cache a missing file),
        // rename is atomic, a script that finishes now writes a new marker
        if (!is_file($path) || !@rename($path, $taken)) {
            return null;
        }

        // an empty line is a run without a source config: it is kept, all selected sources are imported then
        $lines = file($taken, FILE_IGNORE_NEW_LINES);
        safe_unlink($taken);

        if (empty($lines) || in_array('', $lines, true)) {
            return array();
        }

        return array_values(array_unique($lines));
    }

    /**
     * Cache time of xmltv source in days.
     * In auto mode ETag is used if server supports it (returns null),
     * otherwise AUTO_CACHE_FALLBACK_DAYS is used like manually set cache time
     *
     * @param string|float $cache cache parameter of xmltv source
     * @param string $url
     * @return float|int|null
     */
    public static function get_cache_days($cache, $url)
    {
        if (!isset($cache) || $cache === '' || $cache === XMLTV_CACHE_AUTO) {
            $etag = Curl_Wrapper::get_cached_etag($url);
            return empty($etag) ? self::AUTO_CACHE_FALLBACK_DAYS : null;
        }

        return (float)$cache;
    }

    /**
     * check xmltv source and return required flags for indexing
     *
     * @param array $params
     * @param int $index_flag index to be checked
     * @return int
     */
    public static function check_xmltv_source($params, $index_flag)
    {
        hd_debug_print(null, true);

        if (empty($params[PARAM_URI]) || empty($params[PARAM_HASH])) {
            $exception_msg = "XMTLV EPG url not set";
            Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, $exception_msg);
            $index_log = get_temp_path("{$params[PARAM_HASH]}_indexing.log");
            safe_unlink($index_log);
            return 0;
        }

        $url = $params[PARAM_URI];
        $hash = $params[PARAM_HASH];
        if (Epg_Manager_Xmltv::is_index_locked($hash, INDEXING_ALL)) {
            hd_print("Index '$hash' is locked");
            return 0;
        }

        $cache_ttl = !isset($params[PARAM_CACHE]) ? XMLTV_CACHE_AUTO : $params[PARAM_CACHE];

        Dune_Last_Error::clear_last_error(LAST_ERROR_XMLTV);

        $cached_file = self::$cache_dir . $hash . ".xmltv";
        $cached_db = self::$cache_dir . $hash . ".db";
        hd_debug_print_separator();
        hd_debug_print("Checking '$hash' cached xmltv file: $cached_file", true);
        hd_debug_print("Index flag: $index_flag", true);

        $expired = true;
        if (!file_exists($cached_file) || !file_exists($cached_db)) {
            hd_debug_print('Cached xmltv file not exist');
        } else {
            $modify_time_file = filemtime($cached_file);
            hd_debug_print("Xmltv cache ($cache_ttl) last modified: " . date('Y-m-d H:i', $modify_time_file), true);

            $cache_days = self::get_cache_days($cache_ttl, $url);
            if ($cache_days === null) {
                // auto mode, server supports ETag
                $etag = Curl_Wrapper::get_cached_etag($url);
                $res = Curl_Wrapper::getInstance()->download_file($url, false, Curl_Wrapper::USE_ETAG);
                if ($res === false) {
                    // a failed check says nothing about the source, keep the cached file
                    // instead of dropping it for a download that is likely to fail too
                    hd_debug_print("ETag check failed, cached file is kept");
                    $expired = false;
                } else {
                    $code = Curl_Wrapper::get_http_code();
                    hd_debug_print("http code: $code", true);
                    $expired = !($code === 304 || ($code === 200 && Curl_Wrapper::get_response_header('etag') === $etag));

                    if ($expired) {
                        Curl_Wrapper::clear_cached_etag($url);
                    }
                }
            } else if (filesize($cached_file) !== 0) {
                if ($cache_ttl === XMLTV_CACHE_AUTO) {
                    hd_debug_print("No ETag value, use cache time: $cache_days day(s)");
                }
                $max_cache_time = (int)(3600 * 24 * $cache_days);
                $expired_time = $modify_time_file + $max_cache_time;
                hd_debug_print('Xmltv cache expired at: ' . date('Y-m-d H:i', $expired_time), true);
                if ($modify_time_file && $expired_time > time()) {
                    $expired = false;
                }
            }
        }

        $new_index_flag = $index_flag;
        if ($expired) {
            self::clear_epg_files($hash);
            $new_index_flag |= INDEXING_DOWNLOAD;
            hd_debug_print("Xmltv cache '$hash' expired. Indexing flags: $new_index_flag", true);
            $channels_valid = false;
            $entries_valid = false;
        } else {
            hd_debug_print("Cached file '$hash': $cached_file is not expired");
            $indexed = self::get_indexes_info($params);
            // index for picons has not verified because it always exist if channels index is present.
            // An empty table is not an index: a pass creates its table in one transaction and fills it in
            // another, so an indexing killed in between (reboot, crash) leaves it empty. The check runs only
            // when the source is not locked, so a pass in progress is not mistaken for a broken one
            $channels_valid = ($indexed[self::TABLE_CHANNELS] > 0);
            $entries_valid = ($indexed[self::TABLE_ENTRIES] > 0);
        }

        // Drop the passes whose index is already there. $new_index_flag starts as everything the
        // caller asked for and the checks below only ever add to it, so without this it could never
        // reach 0 and every call rebuilt the index from scratch - including the channels pass, which
        // reads the whole file. The picons-only path (delay_load_picons, which asks for
        // INDEXING_CHANNELS alone) paid that on every playlist load.
        if ($channels_valid) {
            $new_index_flag &= ~INDEXING_CHANNELS;
        }

        if ($entries_valid) {
            $new_index_flag &= ~INDEXING_ENTRIES;
        }

        if (!$entries_valid && ($index_flag & INDEXING_ENTRIES) !== 0) {
            $new_index_flag |= INDEXING_ENTRIES;
            hd_debug_print("Xmltv entries '$hash' not valid. Indexing flags: $new_index_flag");
        }

        // not gated on what the caller asked for: the entries index is matched to channels through
        // the aliases in epg_channels, so it is of no use without them
        if (!$channels_valid) {
            $new_index_flag |= INDEXING_CHANNELS;
            hd_debug_print("Xmltv channels '$hash' not valid. Indexing flags: $new_index_flag");
        }

        if ($new_index_flag === 0) {
            hd_debug_print("Xmltv channels and entries index '$hash' are valid");
            return 0;
        }

        // downloaded xmltv file exists, not expired but indexes for channels, picons and positions not exists
        hd_debug_print("Result index flag: $new_index_flag for '$hash'");
        hd_debug_print_separator();
        return $new_index_flag;
    }

    /**
     * Get information about indexes
     *
     * @param array $params
     * @return array
     */
    public static function get_indexes_info($params)
    {
        hd_debug_print(null, true);
        $result = array(self::TABLE_CHANNELS => -1, self::TABLE_PICONS => -1, self::TABLE_ENTRIES => -1, 'epg_ids' => -1);

        $db = self::open_sqlite_db($params[PARAM_HASH], true);
        if (empty($db)) {
            return $result;
        }

        foreach ($result as $key => $name) {
            if ($key === 'epg_ids' || !$db->is_table_exists($key)) continue;

            if ($key === self::TABLE_CHANNELS) {
                $result[$key] = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT_DISTINCT, COLUMN_CHANNEL_ID, $key));
            } else if ($key === self::TABLE_PICONS) {
                $result[$key] = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT, $key));
            } else if ($key === self::TABLE_ENTRIES) {
                $result[$key] = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT, $key));
                $result['epg_ids'] = (int)$db->query_value(sprintf("SELECT COUNT(DISTINCT %s) FROM $key;", COLUMN_CHANNEL_ID));
            }
        }

        hd_debug_print('Indexes info: ' . json_format_unescaped($result));
        return $result;
    }

    /**
     * Download and index xmltv source
     *
     * @param array $params
     * @param int $indexing_flag
     * @param bool $flag_resolved true if $indexing_flag already comes from check_xmltv_source().
     *                            In XMLTV_CACHE_AUTO mode that check issues an ETag request, so
     *                            running it twice costs a second round trip per source.
     * @return void
     */
    public static function reindex_xmltv($params, $indexing_flag, $flag_resolved = false)
    {
        $url_hash = safe_get_value($params, PARAM_HASH);
        if (empty($url_hash) || empty(self::$cache_dir)) {
            self::reindex_xmltv_locked($params, $indexing_flag, $flag_resolved);
            return;
        }

        // one run per source: the per-pid locks below are checked and taken in two steps, so two processes
        // (php_server and a background index_epg.php) could both pass the check and index the same files
        if (!self::acquire_run_lock($url_hash)) {
            hd_debug_print("Source $url_hash is already processed by another process, skipped");
            return;
        }

        try {
            self::reindex_xmltv_locked($params, $indexing_flag, $flag_resolved);
        } catch (Exception $ex) {
            self::release_run_lock($url_hash);
            throw $ex;
        }

        self::release_run_lock($url_hash);
    }

    /**
     * Directory of the run lock of a source. mkdir() is atomic: only one process can create it.
     *
     * @param string $hash
     * @return string
     */
    protected static function get_run_lock_name($hash)
    {
        return self::$cache_dir . $hash . '.run';
    }

    /**
     * Takes the run lock of a source. A lock left by a process that is gone (killed, crashed) is taken over.
     *
     * @param string $hash
     * @return bool
     */
    protected static function acquire_run_lock($hash)
    {
        $dir = self::get_run_lock_name($hash);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            // is_dir() first: the plugin error handler logs even a suppressed mkdir() warning with a backtrace.
            // mkdir() stays the atomic step, a process that loses the race between the two just gets false
            clearstatcache();
            if (!is_dir($dir) && @mkdir($dir, 0755)) {
                file_put_contents("$dir/pid", getmypid());
                return true;
            }

            clearstatcache();
            $pid = self::read_run_lock_pid($dir);
            if ($pid === getmypid()) {
                // the same process: a nested call, the outer one releases the lock
                return true;
            }

            // no pid yet: the owner is between mkdir() and writing it, unless the directory is old
            $stale = $pid !== 0
                ? !send_process_signal($pid, 0)
                : (is_dir($dir) && time() - (int)@filemtime($dir) > 60);
            if (!$stale) {
                return false;
            }

            hd_debug_print("Remove stale run lock of $hash (pid $pid)");
            delete_directory($dir);
        }

        return false;
    }

    /**
     * @param string $hash
     * @return void
     */
    protected static function release_run_lock($hash)
    {
        $dir = self::get_run_lock_name($hash);
        clearstatcache();
        if (self::read_run_lock_pid($dir) === getmypid()) {
            delete_directory($dir);
            clearstatcache();
        }
    }

    /**
     * @param string $dir
     * @return int 0 when there is no pid file
     */
    protected static function read_run_lock_pid($dir)
    {
        return file_exists("$dir/pid") ? (int)file_get_contents("$dir/pid") : 0;
    }

    /**
     * reindex_xmltv() under the run lock of the source
     *
     * @param array $params
     * @param int $indexing_flag
     * @param bool $flag_resolved
     * @return void
     */
    protected static function reindex_xmltv_locked($params, $indexing_flag, $flag_resolved)
    {
        hd_debug_print('Indexing xmltv');

        $url = $params[PARAM_URI];
        $url_hash = $params[PARAM_HASH];

        if (empty($url) || empty($url_hash)) {
            hd_debug_print('Url not set, skipped');
            return;
        }

        $new_flag = $flag_resolved
            ? $indexing_flag
            : Epg_Manager_Xmltv::check_xmltv_source($params, $indexing_flag);
        if ($new_flag <= 0) {
            return;
        }

        $perf = new Perf_Collector();
        $perf->reset('start');

        $cached_file = self::$cache_dir . $url_hash . ".xmltv";
        $params[PARAM_EPG_CACHE_PATH] = $cached_file;

        /// download source
        if ($new_flag & INDEXING_DOWNLOAD) {
            hd_debug_print('Download xmltv');
            // download xmtv is denied if download or any indexing in process
            if (self::is_index_locked($url_hash, INDEXING_ALL)) {
                hd_debug_print('File is indexing or downloading, skipped');
                return;
            }

            Dune_Last_Error::clear_last_error(LAST_ERROR_XMLTV);

            if (preg_match("/jtv.?\.zip$/", basename(urldecode($url)))) {
                $msg = 'Unsupported EPG format (JTV)';
                hd_debug_print($msg);
                Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, $msg);
                return;
            }

            self::lock_index($url_hash, INDEXING_DOWNLOAD);
            $success = false;

            try {
                $perf->setLabel('start_download');
                self::download_xmltv($params);
                $perf->setLabel('start_unpack');
                self::unpack_xmltv($params);
                $success = true;
            } catch (Exception $ex) {
                hd_debug_print($ex->getMessage());
                Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, $ex->getMessage());
                safe_unlink($cached_file);
            }

            self::unlock_index($url_hash, INDEXING_DOWNLOAD);

            if (!$success) {
                return;
            }
        }

        if (!file_exists($cached_file)) {
            hd_debug_print("reindex_xmltv: Cache file $cached_file not exist");
            return;
        }

        if (($new_flag & (INDEXING_CHANNELS | INDEXING_ENTRIES)) !== 0) {
            self::index_source($params, $perf);
        }

        if ($perf->getLabelsCount() > 1) {
            $report = $perf->getFullReport();
            hd_debug_print("Reindexing XMLTV source done: {$report[Perf_Collector::TIME]} secs");
            hd_print_separator();
        }
    }

    /**
     * Import indexing log to plugin logs
     *
     * @param array $sources_hash
     * @return int  0 - if no locks and no imports,
     *              1 - if all import successful and no other active locks,
     *              2 - if any active source is locked
     *             -1 - if no locks and no imports but has error
     *             -2 - if import successful and no other active locks but some error occurred
     */
    public static function import_indexing_log($sources_hash)
    {
        $has_locks = false;
        if (empty($sources_hash)) {
            return 0;
        }

        $has_imports = false;
        foreach ($sources_hash as $hash) {
            if (self::is_index_locked($hash, INDEXING_ALL)) {
                $has_locks = true;
                continue;
            }

            $index_log = get_temp_path("{$hash}_indexing.log");
            if (file_exists($index_log)) {
                hd_debug_print("Read epg indexing log $index_log...");
                hd_print_separator();
                $logfile = file_get_contents($index_log);
                foreach (explode(PHP_EOL, $logfile) as $l) {
                    hd_print(preg_replace("|^\[[\d:-]+\s(.*)$|", "[$1", rtrim($l)));
                }
                hd_print_separator();
                hd_debug_print('Read finished');
                safe_unlink($index_log);
                $has_imports = true;
            }

            $error_log = get_temp_path("{$hash}_bg_error.log");
            if (file_exists($error_log)) {
                $error_file = file_get_contents($error_log);
                if (!empty($error_file)) {
                    hd_debug_print("Read indexing error log $error_log...");
                    hd_print_separator();
                    foreach (explode(PHP_EOL, $error_file) as $l) {
                        if (!empty($l)) {
                            hd_print($l);
                        }
                    }
                    hd_print_separator();
                    $has_imports = true;
                }
            }
            safe_unlink($error_log);
        }

        if ($has_locks) {
            return 2;
        }

        $last_error = Dune_Last_Error::get_last_error(LAST_ERROR_XMLTV, false);

        if ($has_imports) {
            return empty($last_error) ? 1 : -1;
        }

        return empty($last_error) ? 0 : -2;
    }

    /**
     * @param array $params
     * @param string $tag
     * @param float $time
     * @return void
     */
    public static function update_stat($params, $tag, $time)
    {
        $db = self::open_sqlite_db($params[PARAM_HASH], false);
        if (empty($db)) {
            return;
        }

        $query = self::CREATE_STAT_TABLE;
        $db->exec($query);

        $query = sprintf('INSERT OR REPLACE INTO %s (%s,%s) VALUES (%s, %f);',
            self::TABLE_STAT, COLUMN_NAME, COLUMN_VALUE, Sql_Wrapper::sql_quote($tag), $time);
        $db->exec($query);
    }

    /**
     * @param array $params
     * @return array
     */
    public static function get_stat($params)
    {
        $db = self::open_sqlite_db($params[PARAM_HASH], true);
        if (empty($db)) {
            return array();
        }

        $query = sprintf('SELECT %s, %s FROM %s;', COLUMN_NAME, COLUMN_VALUE, self::TABLE_STAT);
        $values = $db->fetch_array($query);

        $stat = array();
        foreach ($values as $v) {
            $stat[$v[COLUMN_NAME]] = floatval($v[COLUMN_VALUE]);
        }

        return $stat;
    }

    /**
     * Check if lock for specified cache is exist
     *
     * @param string $hash
     * @param int $index_flag
     * @return bool
     */
    public static function is_index_locked($hash, $index_flag)
    {
        $locked = false;
        foreach (self::$index_flags as $flag) {
            if ($index_flag & $flag) {
                $dirs = glob(self::get_lock_name($hash, $flag, '*'), GLOB_ONLYDIR);
                $locked |= !empty($dirs);
            }
        }

        return $locked;
    }

    /**
     * Check if any locks for all sources and return name of locks
     *
     * @return bool|array
     */
    public static function get_any_index_locked()
    {
        $dirs = glob(self::get_lock_name('', 0), GLOB_ONLYDIR);

        foreach ($dirs as $dir) {
            $locks[] = basename($dir);
        }

        return empty($locks) ? false : $locks;
    }

    /**
     * clear cache for selected filename (hash) mask
     *
     * @param string|null $hash
     * @return void
     */
    public static function clear_epg_files($hash = '')
    {
        hd_debug_print(null, true);

        if (empty(self::$cache_dir)) {
            hd_debug_print('Cache directory not set');
            return;
        }

        $dirs = glob(self::get_lock_name($hash, 0, '*'), GLOB_ONLYDIR);
        $locks = array();
        foreach ($dirs as $dir) {
            hd_debug_print("Found locks: $dir");
            $locks[] = $dir;
        }

        // the run locks too (see acquire_run_lock()), their processes are stopped with the per-pid locks below
        foreach ((array)glob(self::$cache_dir . (empty($hash) ? '*' : $hash) . '.run', GLOB_ONLYDIR) as $run_lock) {
            hd_debug_print("Remove run lock: $run_lock");
            delete_directory($run_lock);
        }

        foreach ($locks as $lock) {
            $ar = explode('_', basename($lock));
            $pid = (int)end($ar);

            if ($pid !== 0 && send_process_signal($pid, 0)) {
                hd_debug_print("Kill process $pid");
                // its children first: the native xmltv_indexer started by it would go on writing the removed files
                shell_exec("pkill -P $pid >/dev/null 2>&1; kill $pid");
            }
            hd_debug_print("Remove lock: $lock");
            delete_directory($lock);
        }

        if (empty($hash)) {
            self::$epg_db = array();
        } else if (isset(self::$epg_db[$hash])) {
            unset(self::$epg_db[$hash]);
        }

        // ETags are stored by url, the cached files by the source hash
        if (empty($hash)) {
            $urls = array();
            foreach (glob(self::$cache_dir . '*.url') as $url_file) {
                $urls[] = trim(file_get_contents($url_file));
            }
            if (!is_null(self::$xmltv_sources)) {
                foreach (self::$xmltv_sources as $params) {
                    $urls[] = safe_get_value($params, PARAM_URI);
                }
            }
        } else {
            $urls = array(self::get_source_url($hash));
        }

        foreach (array_unique(array_filter($urls)) as $url) {
            Curl_Wrapper::clear_cached_etag($url);
        }

        $files = self::$cache_dir . $hash . "*";
        hd_debug_print("clear epg files: $files");
        array_map('unlink', glob($files));

        clearstatcache();
        hd_debug_print('Storage space:  ' . HD::get_storage_size(self::$cache_dir));
    }

    /**
     * Remove cached files of the sources not refreshed for a given number of days.
     * All files of a source start with its hash. The .xmltv file keeps the server time,
     * so a source is judged by its newest file (.db and .url are written locally).
     * Sources that are being indexed (locked) are skipped.
     *
     * @param int $max_age_days
     * @return void
     */
    public static function clear_old_epg_files($max_age_days)
    {
        if (empty(self::$cache_dir)) {
            return;
        }

        $locked = array();
        foreach (glob(self::get_lock_name('', 0, '*'), GLOB_ONLYDIR) as $lock) {
            $locked[strtok(basename($lock), '_.')] = true;
        }

        $newest = array();
        foreach (glob(self::$cache_dir . '*') as $file) {
            $hash = strtok(basename($file), '_.');
            if ($hash === false || isset($locked[$hash])) continue;

            $mtime = filemtime($file);
            if (!isset($newest[$hash]) || $newest[$hash] < $mtime) {
                $newest[$hash] = $mtime;
            }
        }

        $expired_time = time() - $max_age_days * 86400;
        foreach ($newest as $hash => $mtime) {
            if ($mtime < $expired_time) {
                hd_debug_print("Xmltv cache '$hash' is not updated since " . date('Y-m-d H:i', $mtime));
                self::clear_epg_files($hash);
            }
        }
    }

    /**
     * Get url of xmltv source by its hash
     *
     * @param string $hash
     * @return string
     */
    public static function get_source_url($hash)
    {
        $url_file = self::$cache_dir . "$hash.url";
        if (file_exists($url_file)) {
            return trim(file_get_contents($url_file));
        }

        if (!is_null(self::$xmltv_sources)) {
            return safe_get_value(self::$xmltv_sources->get($hash), PARAM_URI, '');
        }

        return '';
    }

    /**
     * @param array $params
     * @return array
     */
    public static function get_all_xmltv_ids($params)
    {
        $db = self::open_indexed_db($params);
        if ($db === null) {
            return array();
        }

        $query = sprintf('SELECT DISTINCT ch.%s, ch.%s FROM %s AS ch JOIN %s AS ent WHERE ch.%s != ch.%s AND ch.%s=ent.%s ORDER BY ch.%s;',
            COLUMN_CHANNEL_ID, COLUMN_ALIAS, self::TABLE_CHANNELS, self::TABLE_ENTRIES,
            COLUMN_ALIAS, COLUMN_CHANNEL_ID, COLUMN_CHANNEL_ID, COLUMN_CHANNEL_ID, COLUMN_ALIAS);

        $rows = $db->fetch_array($query);
        $channels[COLUMN_EPG_ID] = array_unique(extract_column($rows, COLUMN_CHANNEL_ID));
        $channels[COLUMN_EPG_ALIASES] = extract_column($rows, COLUMN_ALIAS);

        return $channels;
    }

    ///////////////////////////////////////////////////////////////////////////////
    /// protected static methods

    /**
     * Read only database of the source, when its channels and programs are indexed
     *
     * @param array $params
     * @return Sql_Wrapper|null
     */
    protected static function open_indexed_db($params)
    {
        $db = self::open_sqlite_db($params[PARAM_HASH], true);
        if ($db === false) {
            hd_debug_print("Problem with open SQLite db: '{$params[PARAM_HASH]}.db'! Possible database not exist");
            return null;
        }

        if (!self::is_all_indexes_valid($params[PARAM_HASH], array(self::TABLE_CHANNELS, self::TABLE_ENTRIES))) {
            hd_debug_print("EPG for {$params[PARAM_URI]} not indexed!");
            return null;
        }

        return $db;
    }

    /**
     * Set and create cache dir
     *
     * @param string $cache_dir
     * @return void
     */
    public static function set_cache_dir($cache_dir)
    {
        self::$cache_dir = get_slash_trailed_path($cache_dir);
        create_path(self::$cache_dir);

        hd_print_separator();
        hd_print('XMLTV cache folder:      ' . self::$cache_dir);
        hd_print('Storage space:           ' . HD::get_storage_size(self::$cache_dir));
    }

    /**
     * @param string $hash
     * @param int $index_flag
     * @return void
     */
    protected static function lock_index($hash, $index_flag)
    {
        foreach (self::$index_flags as $flag) {
            if ($index_flag & $flag) {
                self::set_lock(self::get_lock_name($hash, $flag), true);
            }
        }
    }

    /**
     * @param string $hash
     * @param int $index_flag
     * @return void
     */
    protected static function unlock_index($hash, $index_flag)
    {
        foreach (self::$index_flags as $flag) {
            if ($index_flag & $flag) {
                self::set_lock(self::get_lock_name($hash, $flag), false);
            }
        }
    }

    /**
     * @param string $name
     * @param bool $lock
     * @return void
     */
    protected static function set_lock($name, $lock)
    {
        if ($lock) {
            if (!create_path($name, 0644)) {
                hd_debug_print("Directory '$name' was not created");
            } else {
                hd_debug_print("Lock $name");
            }
        } else if (is_dir($name)) {
            hd_debug_print("Unlock $name");
            delete_directory($name);
            clearstatcache();
        }
    }

    /**
     * If $hash is empty return glob mask for all locks in cache dir *.?lock
     * If $index_flag == 0 return glob mask for any lock for $hash and $pid .?lock
     * @param string $hash
     * @param int $index_flag
     * @param string $pid
     * @return string
     */
    protected static function get_lock_name($hash, $index_flag, $pid = '')
    {
        $pid = empty($pid) ? getmypid() : $pid;

        if ($index_flag === INDEXING_DOWNLOAD) {
            $ext = self::$cache_dir . $hash . "_$pid.dlock";
        } else if ($index_flag === INDEXING_CHANNELS) {
            $ext = self::$cache_dir . $hash . "_$pid.clock";
        } else if ($index_flag === INDEXING_ENTRIES) {
            $ext = self::$cache_dir . $hash . "_$pid.elock";
        } else if (empty($hash)) {
            $ext = self::$cache_dir . "*.?lock";
        } else {
            $ext = self::$cache_dir . $hash . "_$pid.?lock";
        }

        return $ext;
    }

    /**
     * Path of the native indexer bin/xmltv_indexer (built from arm_indexer). It is the only XMLTV
     * indexer: it builds epg_channels, epg_picons and epg_entries and also reads the blocks past
     * 2Gb that php (32-bit integers, fseek() fails beyond PHP_INT_MAX) cannot address.
     *
     * @return string
     */
    protected static function get_index_helper()
    {
        return get_install_path('bin/' . self::INDEX_HELPER);
    }

    /**
     * Shell command prefix that starts the native indexer, already escaped. On the limited apk it goes
     * through the system loader, see get_bin_loader().
     *
     * @return string
     */
    protected static function get_index_helper_cmd()
    {
        return get_bin_cmd(self::get_index_helper());
    }

    /**
     * Can the native indexer be started on this box? Only the limited apk is probed: there the helper
     * has to start through the system loader, a box where it does not cannot index XMLTV at all.
     *
     * @return bool
     */
    public static function can_use_helper()
    {
        static $can = null;

        if ($can === null) {
            $reason = '';
            if (is_limited_apk()) {
                // without arguments the helper prints its usage, which starts with its name
                $out = (string)shell_exec(self::get_index_helper_cmd() . ' 2>&1');
                if (strpos($out, self::INDEX_HELPER) !== 0) {
                    $reason = 'limited apk, does not start via ' . get_bin_loader(self::get_index_helper()) . ': ' . substr(trim($out), 0, 200);
                }
            }

            $can = ($reason === '');
            self::$helper_skip_reason = $reason;
            if (!$can) {
                hd_debug_print(self::INDEX_HELPER . ' can not be started: ' . $reason);
            }
        }

        return $can;
    }

    /**
     * Why the native indexer can not be started, empty when it can. Only meaningful once
     * can_use_helper() has been called.
     *
     * @return string
     */
    public static function get_helper_reason()
    {
        return self::$helper_skip_reason;
    }

    /**
     * Build the whole index of the downloaded source with the native indexer.
     *
     * The helper drops and recreates epg_channels, epg_picons and epg_entries itself and records its own
     * per-pass timings in epg_stat, so no php connection may hold the database open while it runs.
     *
     * @param array $params
     * @param Perf_Collector $perf
     * @return bool false when no index was built: the helper can not be started, failed (exit code not 0)
     *              or found no programmes
     */
    protected static function index_source($params, $perf)
    {
        $url_hash = $params[PARAM_HASH];
        $cached_file = $params[PARAM_EPG_CACHE_PATH];

        if (!self::can_use_helper()) {
            $msg = 'XMLTV indexer can not be started: ' . self::$helper_skip_reason;
            hd_debug_print($msg);
            Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, $msg);
            return false;
        }

        $db = self::open_sqlite_db($url_hash, false);
        if ($db === false) {
            hd_debug_print("reindex_xmltv: Can't open db: $url_hash");
            return false;
        }

        hd_debug_print("Indexing '$cached_file' by '{$params[PARAM_URI]}'", true);
        self::lock_index($url_hash, INDEXING_CHANNELS | INDEXING_ENTRIES);
        $perf->setLabel('start_helper');

        $cmd = sprintf('%s index %s %s 2>&1',
            self::get_index_helper_cmd(), escapeshellarg($cached_file), escapeshellarg($db->get_db_path()));
        hd_debug_print("exec: $cmd", true);

        // the helper writes the same database, so nothing of ours may be holding it open
        $db->close();
        unset(self::$epg_db[$url_hash]);

        $lines = array();
        $rc = -1;
        exec($cmd, $lines, $rc);
        $out = trim(implode("\n", $lines));
        hd_debug_print(self::INDEX_HELPER . " (exit code $rc): $out");

        $perf->setLabel('end_helper');

        /** @var array $m */
        $indexed = ($rc === 0 && preg_match('/\bentries=(\d+)/', $out, $m) && (int)$m[1] !== 0);
        if (!$indexed) {
            $msg = $rc === 0
                ? 'No EPG entries found in XMLTV source'
                : "XMLTV indexing failed (exit code $rc): " . substr($out, 0, 200);
            hd_debug_print($msg);
            Dune_Last_Error::set_last_error(LAST_ERROR_XMLTV, $msg);
        } else {
            $db = self::open_sqlite_db($url_hash, true);
            if ($db !== false) {
                $channels = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT_DISTINCT, COLUMN_CHANNEL_ID, self::TABLE_CHANNELS));
                $picons = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT, self::TABLE_PICONS));
                $total_epg = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT_DISTINCT, COLUMN_CHANNEL_ID, self::TABLE_ENTRIES));
                $total_blocks = (int)$db->query_value(sprintf(Sql_Wrapper::SELECT_COUNT, self::TABLE_ENTRIES));
                hd_debug_print("Total channels id's: $channels");
                hd_debug_print("Total known picons:  $picons");
                hd_debug_print("Total unique epg id's indexed: $total_epg, total blocks: $total_blocks");
            }

            $report = $perf->getFullReport('start_helper', 'end_helper');
            hd_debug_print("Indexing with " . self::INDEX_HELPER . ": {$report[Perf_Collector::TIME]} secs");
            hd_debug_print('Storage space:       ' . HD::get_storage_size(self::$cache_dir));
            hd_print_separator();
        }

        self::unlock_index($url_hash, INDEXING_CHANNELS | INDEXING_ENTRIES);
        return $indexed;
    }

    /**
     * Read one indexed block out of the cached xmltv file.
     *
     * Blocks that end inside the first 2Gb are read through the already open handle. Past that
     * this php cannot seek at all, so the bytes are fetched with the native helper - the index may
     * well contain such offsets, because the helper is what wrote them.
     *
     * @param resource $handle
     * @param string $cached_file
     * @param int|string $start
     * @param float $length
     * @return string|false
     */
    protected static function read_cached_range($handle, $cached_file, $start, $length)
    {
        $end = (float)$start + $length;
        if ($end <= PHP_INT_MAX) {
            if (fseek32($handle, (int)$start) !== 0) {
                hd_debug_print("Can't seek to $start in $cached_file");
                return false;
            }
            return fread($handle, (int)$length);
        }

        $cmd = sprintf('%s range %s %s %s',
            self::get_index_helper_cmd(),
            escapeshellarg($cached_file),
            sprintf('%.0f', (float)$start),
            sprintf('%.0f', $length));

        hd_debug_print("Read block over the 2Gb mark: $cmd", true);
        $block = shell_exec($cmd);

        return ($block === null || $block === '') ? false : $block;
    }

    /**
     * @param array $params
     * @param array $channel_row
     * @return array|null
     */
    protected static function load_program_index($params, $channel_row)
    {
        $channel_positions = array();

        if (!self::is_all_indexes_valid($params[PARAM_HASH], array(self::TABLE_CHANNELS, self::TABLE_ENTRIES))) {
            hd_debug_print("EPG for {$params[PARAM_URI]} not indexed!");
            return $channel_positions;
        }

        $aliases = Sql_Wrapper::sql_make_list_from_values(
            array_unique(Default_Dune_Plugin::make_epg_ids($channel_row))
        );

        hd_debug_print("Search for aliases: $aliases", true);

        $db = self::open_sqlite_db($params[PARAM_HASH], true);
        if ($db === false) {
            hd_debug_print("Problem with open SQLite db: '{$params[PARAM_HASH]}.db'! Possible database not exist");
            return $channel_positions;
        }

        if ($db->is_table_exists(self::TABLE_CHANNELS)) {
            $query = sprintf('SELECT DISTINCT %s FROM %s WHERE %s IN (%s);',
                COLUMN_CHANNEL_ID, self::TABLE_CHANNELS, COLUMN_ALIAS, $aliases);
            $channel_ids = $db->fetch_array($query, COLUMN_CHANNEL_ID);
        }

        if (empty($channel_ids)) {
            hd_debug_print("No channel_id found for aliases: $aliases");
            return $channel_positions;
        }

        $channel_id = $channel_row[COLUMN_CHANNEL_ID];
        $channel_title = $channel_row[COLUMN_TITLE];
        hd_debug_print("Found EPG id's: " . json_format_unescaped($channel_ids), true);
        hd_debug_print("Load position indexes for: $channel_id ($channel_title)", true);

        if ($db->is_table_exists(self::TABLE_ENTRIES)) {
            // grouped by channel id: one id can be split into several blocks (e.g. a feed written day by day)
            $query = sprintf('SELECT %s, %s, %s FROM %s WHERE %s ORDER BY %s;',
                COLUMN_CHANNEL_ID, COLUMN_START, COLUMN_END, self::TABLE_ENTRIES,
                Sql_Wrapper::sql_make_where_clause($channel_ids, COLUMN_CHANNEL_ID), COLUMN_CHANNEL_ID);
            $channel_positions = $db->fetch_array($query);
        }

        if (empty($channel_positions)) {
            $ids = Sql_Wrapper::sql_make_list_from_values($channel_ids);
            hd_debug_print("No positions found for channel $channel_id ($channel_title) and channel id's: $ids");
        }

        return $channel_positions;
    }

    /**
     * Check is all indexes is valid
     *
     * @param string $hash
     * @param array $names
     * @return bool
     */
    protected static function is_all_indexes_valid($hash, $names)
    {
        $db = self::open_sqlite_db($hash, true);
        if ($db === false) {
            return false;
        }

        foreach ($names as $name) {
            if (!$db->is_table_exists($name)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Sets the end of the programmes without 'stop' (optional in XMLTV): the start of the next one,
     * one hour for the last one. Programmes that end before the day are dropped.
     *
     * @param array $day_items start => programme, end_tm_sec null for an unknown end
     * @param int $day_start_ts
     * @return array
     */
    public static function close_open_ends($day_items, $day_start_ts)
    {
        ksort($day_items);
        $starts = array_keys($day_items);
        $result = array();
        foreach ($starts as $i => $start) {
            $item = $day_items[$start];
            if (is_null($item[PluginTvEpgProgram::end_tm_sec])) {
                $item[PluginTvEpgProgram::end_tm_sec] = isset($starts[$i + 1]) ? $starts[$i + 1] : $start + 3600;
            }

            // kept by the day filter only because its end was unknown
            if ($item[PluginTvEpgProgram::end_tm_sec] < $day_start_ts) continue;

            $result[$start] = $item;
        }

        return $result;
    }

    /**
     * @param DOMElement $node
     * @param string $name
     * @return string
     */
    public static function get_node_value($node, $name)
    {
        $value = '';
        foreach ($node->getElementsByTagName($name) as $element) {
            if (!empty($element->nodeValue)) {
                $value = $element->nodeValue;
                break;
            }
        }

        return $value;
    }

    /**
     * @param DOMElement $node
     * @param string $name
     * @return array
     */
    public static function get_node_values($node, $name)
    {
        $values = array();
        foreach ($node->getElementsByTagName($name) as $element) {
            if (!empty($element->nodeValue)) {
                $values[] = $element->nodeValue;
            }
        }

        return $values;
    }

    /**
     * @param DOMElement $node
     * @param string $name
     * @param string $attribute
     * @return string
     */
    protected static function get_node_attribute($node, $name, $attribute)
    {
        $value = '';
        foreach ($node->getElementsByTagName($name) as $element) {
            $value = $element->getAttribute($attribute);
            break;
        }

        return $value;
    }

    /**
     * open sqlite database
     * @param string $db_name
     * @param bool $readonly
     * @return Sql_Wrapper|bool
     */
    protected static function open_sqlite_db($db_name, $readonly)
    {
        $db_file = self::$cache_dir . $db_name . ".db";
        // the background indexer replaces the file, a cached wrapper would keep reading the deleted one
        clearstatcache();
        $inode = file_exists($db_file) ? fileinode($db_file) : false;
        // in read-only database can't be created
        if ($readonly && $inode === false) {
            return false;
        }

        // if database not exist or requested mode is read-write create new database
        if (!isset(self::$epg_db[$db_name])
            || (!$readonly && self::$epg_db[$db_name]->is_readonly())
            || self::$epg_db_inode[$db_name] !== $inode) {
            hd_debug_print("Open new wrapper for: '$db_file'", true);
            if (isset(self::$epg_db[$db_name])) {
                self::$epg_db[$db_name]->close();
                unset(self::$epg_db[$db_name]);
            }
            $flags = $readonly ? SQLITE3_OPEN_READONLY : (SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
            $db = new Sql_Wrapper($db_file, $flags);
            if (!$db->is_valid()) {
                return false;
            }
            self::$epg_db[$db_name] = $db;
            clearstatcache();
            self::$epg_db_inode[$db_name] = file_exists($db_file) ? fileinode($db_file) : false;
        }

        return self::$epg_db[$db_name];
    }

    /**
     * @param array $params
     * @return void
     * @throws Exception
     */
    protected static function download_xmltv($params)
    {
        $url = $params[PARAM_URI];
        $cached_file = $params[PARAM_EPG_CACHE_PATH];

        hd_debug_print("Download xmltv source: $url");
        hd_debug_print('Storage space:  ' . HD::get_storage_size(self::$cache_dir));

        $perf = new Perf_Collector();

        $perf->reset('start_download');

        $tmp_filename = $cached_file . ".tmp";
        safe_unlink($tmp_filename);
        safe_unlink("$cached_file.stat");

        hd_debug_print("Download: $url");
        Curl_Wrapper::clear_cached_etag($url);

        $curl_wrapper = Curl_Wrapper::getInstance();
        $curl_wrapper->set_connect_timeout($params[PARAM_CURL_CONNECT_TIMEOUT]);
        $curl_wrapper->set_download_timeout($params[PARAM_CURL_DOWNLOAD_TIMEOUT]);
        if (!$curl_wrapper->download_file($url, $tmp_filename, Curl_Wrapper::USE_ETAG)) {
            $http_code = http_status_code_with_text(Curl_Wrapper::get_http_code());
            if (Curl_Wrapper::get_error_no() !== 0) {
                $msg = "CURL errno: " . Curl_Wrapper::get_error_no() . "\n" . Curl_Wrapper::get_error_desc() . "\nHTTP code: $http_code";
            } else {
                $msg = "HTTP request failed ($http_code)";
            }

            safe_unlink($tmp_filename);
            throw new Exception("Can't download file\n$msg");
        }

        $http_code = Curl_Wrapper::get_http_code();
        if ($http_code !== 200) {
            safe_unlink($tmp_filename);
            throw new Exception('Download error (' . http_status_code_with_text($http_code) . ") $url\n\n"
                . Curl_Wrapper::get_raw_response_headers());
        }

        $perf->setLabel('end_download');
        // remember the url of the source to find its ETag when clearing cached files
        file_put_contents(preg_replace('/\.xmltv$/', '.url', $cached_file), $url);
        $file_time = filemtime($tmp_filename);
        $dl_time = $perf->getReportItem(Perf_Collector::TIME, 'start_download', 'end_download');
        $file_size = filesize($tmp_filename);
        $bps = $file_size / max($dl_time, 0.001);
        $si_prefix = array('B/s', 'KB/s', 'MB/s');
        $base = 1024;
        $class = min((int)log($bps, $base), count($si_prefix) - 1);
        $speed = sprintf('%1.2f', $bps / pow($base, $class)) . ' ' . $si_prefix[$class];

        hd_debug_print('ETag value:     ' . trim(Curl_Wrapper::get_cached_etag($url), '"'));
        hd_debug_print('Modify time:    ' . date('Y-m-d H:i', $file_time));
        hd_debug_print("Download size:  $file_size bytes");
        hd_debug_print("Download time:  $dl_time secs");
        hd_debug_print("Download speed: $speed");
        hd_debug_print('Storage space:  ' . HD::get_storage_size(self::$cache_dir));
        hd_print_separator();
        self::update_stat($params, 'download', $dl_time);
        self::update_stat($params, 'download_size', $file_size);
    }

    /**
     * @param array $params
     * @return void
     * @throws Exception
     */
    protected static function unpack_xmltv($params)
    {
        $cached_file = $params[PARAM_EPG_CACHE_PATH];
        hd_debug_print("Remove cached file: $cached_file");
        safe_unlink($cached_file);

        $perf = new Perf_Collector();
        $perf->reset('start_unpack');

        $tmp_filename = $cached_file . ".tmp";
        if (!file_exists($tmp_filename)) {
            throw new Exception("$tmp_filename is not exists");
        }

        $file_time = filemtime($tmp_filename);
        $handle = fopen($tmp_filename, "rb");
        // more than the signatures need: a plain xml may start with a BOM, spaces or <!DOCTYPE
        $hdr = (string)fread($handle, 256);
        fclose($handle);

        if (0 === mb_strpos($hdr, "\x1f\x8b\x08")) {
            hd_debug_print('GZ signature:  ' . bin2hex(substr($hdr, 0, 3)), true);
            $gz_filename = $cached_file . '.gz';
            if (!rename($tmp_filename, $gz_filename)) {
                throw new Exception("Failed to rename $tmp_filename to $gz_filename");
            }
            $tmp_filename = $gz_filename;
            hd_debug_print("ungzip $tmp_filename to $cached_file");
            $cmd = "gzip -d " . escapeshellarg($tmp_filename) . " 2>&1";
            /** @var int $ret */
            $out = system($cmd, $ret);
            clearstatcache();
            if ($ret > 1 || !file_exists($cached_file)) {
                // gzip keeps the .gz when it fails, it must not stay in the cache
                safe_unlink($tmp_filename);
                safe_unlink($cached_file);
                throw new Exception("Failed to unpack $tmp_filename (error code: $ret)\n$out");
            }
            if ($ret === 1) {
                hd_debug_print("Unpack $tmp_filename with error code: $ret\n$out");
            }
            // %u: a file over 2Gb gives a negative size on this 32-bit php
            $size = (float)sprintf('%u', filesize($cached_file));
            if ($size == 0) {
                safe_unlink($cached_file);
                throw new Exception('Unpacked file empty!');
            }
            touch($cached_file, $file_time);
            $action = 'UnGZip:';
        } else if (0 === mb_strpos($hdr, "\x50\x4b\x03\x04")) {
            hd_debug_print('ZIP signature: ' . bin2hex(substr($hdr, 0, 4)), true);
            self::unzip_xmltv($tmp_filename, $cached_file);
            safe_unlink($tmp_filename);
            clearstatcache();
            $size = filesize($cached_file);
            touch($cached_file, $file_time);
            $action = 'UnZip: ';
        } else if (self::is_xml_header($hdr)) {
            hd_debug_print('XML signature: ' . substr(ltrim($hdr), 0, 5), true);
            rename($tmp_filename, $cached_file);
            $size = filesize($cached_file);
            touch($cached_file, $file_time);
            $action = 'Copy:  ';
        } else {
            hd_debug_print('Unknown signature: ' . bin2hex($hdr), true);
            throw new Exception(TR::load('err_unknown_file_type'));
        }

        $unpack_time = $perf->getReportItemCurrent(Perf_Collector::TIME);
        hd_debug_print("Cached file:   $cached_file");
        hd_debug_print("$action        " . format_size($size));
        hd_debug_print("Time:          $unpack_time secs");
        hd_debug_print('Storage space: ' . HD::get_storage_size(self::$cache_dir));
        hd_print_separator();

        self::update_stat($params, 'unpack', $unpack_time);
        self::update_stat($params, 'unpack_size', $size);
    }

    /**
     * A plain xmltv: '<?xml', '<!DOCTYPE tv' or '<tv' after an optional UTF-8 BOM and spaces
     *
     * @param string $hdr first bytes of the file
     * @return bool
     */
    protected static function is_xml_header($hdr)
    {
        if (strncmp($hdr, "\xEF\xBB\xBF", 3) === 0) {
            $hdr = substr($hdr, 3);
        }
        $hdr = ltrim($hdr);

        return strncmp($hdr, '<?xml', 5) === 0 || strncasecmp($hdr, '<!DOCTYPE', 9) === 0 || strncmp($hdr, '<tv', 3) === 0;
    }

    /**
     * Unpack xmltv from zip archive. Archive must contain the only file.
     *
     * @param string $zip_file
     * @param string $cached_file
     * @return void
     * @throws Exception
     */
    protected static function unzip_xmltv($zip_file, $cached_file)
    {
        if (!class_exists('ZipArchive')) {
            // busybox unzip, -p writes the content of the archive to stdout
            $cmd = 'unzip -p ' . escapeshellarg($zip_file) . ' > ' . escapeshellarg($cached_file) . ' 2>/dev/null';
            /** @var int $ret */
            system($cmd, $ret);
            if ($ret !== 0 || !file_exists($cached_file) || filesize($cached_file) === 0) {
                safe_unlink($cached_file);
                throw new Exception("Failed to unpack $zip_file (error code: $ret)");
            }
            return;
        }

        $zip = new ZipArchive();
        $res = $zip->open($zip_file);
        if ($res !== true) {
            throw new Exception("Failed to open $zip_file (error code: $res)");
        }

        if ($zip->numFiles === 0) {
            $zip->close();
            throw new Exception(TR::t('err_empty_zip__1', $zip_file));
        }

        if ($zip->numFiles > 1) {
            $zip->close();
            throw new Exception("Too many files in zip archive, wrong format??!\n$zip_file");
        }

        $filename = $zip->getNameIndex(0);
        hd_debug_print("zip list: $filename");
        $in = $zip->getStream($filename);
        $out = fopen($cached_file, 'wb');
        if ($in === false || $out === false) {
            if ($in) fclose($in);
            if ($out) fclose($out);
            $zip->close();
            safe_unlink($cached_file);
            throw new Exception("Failed to unpack $zip_file");
        }

        $size = stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        $zip->close();

        if (empty($size)) {
            safe_unlink($cached_file);
            throw new Exception("Failed to unpack $zip_file");
        }
    }

    /**
     * Whether the plugin is shown: one of its screens, its TV pane of the main screen or playback
     *
     * @return bool
     */
    protected static function is_plugin_shown()
    {
        $port = http_local_port();
        $status = json_decode(shell_exec('wget -q -O - "http://127.0.0.1:' . $port . '/cgi-bin/do?cmd=ui_state&result_syntax=json"'));

        $navigator_newui_top = safe_get_value($status->ui_state->screen, 'navigator_top_item_id');
        $folder_type = safe_get_value($status->ui_state->screen, 'folder_type');
        $folder_id = safe_get_value($status->ui_state->screen, 'folder_id');

        // "folder_type": "PluginRows.proiptv",
        // "folder_type": "PluginRegular.proiptv",
        $is_our_screen = strpos($folder_type, '.proiptv') !== false;

        // Special case if user select only TV top menu without dive down to plugin folders and only my plugin is set as main TV
        // "navigator_top_item_id": "plugin:shell_ext:tv",
        // "folder_type": "RowsMenu",
        // "folder_id": "rows_menu://home",
        $is_newui_top = Starnet_Epfs_Handler::get_current_epfs_plugin() === get_plugin_name()
            && $navigator_newui_top == 'plugin:shell_ext:tv'
            && $folder_type == 'RowsMenu'
            && $folder_id == 'rows_menu://home';

        // Check if some channel is playing now. But need to be sure that is our channels
        $is_play = (isset($status->playback_state) && $status->playback_state === "playing");

        return $is_play || $is_our_screen || $is_newui_top;
    }
}
