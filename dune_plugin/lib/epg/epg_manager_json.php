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

class ChannelInfo
{
    /**
     * contains known channels epg_id and aliases
     * @var array
     */
    public $info = array();

    /**
     * known epg ids in lower case mapped to the original epg id
     * @var array
     */
    public $lower_ids = array();

    /**
     * contains timestamp of the last update
     * @var int
     */
    public $expired = 0;

    /**
     * info is valid
     * @var bool
     */
    public $valid = false;
}

class Epg_Manager_Json
{
    const EPG_ROOT = 'epg_root';
    const EPG_START = 'epg_start';
    const EPG_END = 'epg_end';
    const EPG_NAME = 'epg_name';
    const EPG_DESC = 'epg_desc';
    const EPG_URL = 'epg_url';
    const EPG_ICON = 'epg_icon';
    const EPG_TIME_FORMAT = 'epg_time_format';
    const EPG_TIMEZONE = 'epg_timezone';

    /**
     * @var Default_Dune_Plugin
     */
    protected $plugin;

    /**
     * contains known channels epg_id and aliases
     * @var ChannelInfo[]
     */
    protected static $all_channels_info = array();

    /**
     * path where cache is stored
     * @var string
     */
    protected static $cache_dir;

    /**
     * @param Default_Dune_Plugin $plugin
     */
    public function __construct($plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * @param array $preset
     * @param int $day_start_ts
     * @param string $epg_id
     * @return string
     */
    public static function get_epg_url($preset, $day_start_ts, $epg_id)
    {
        if (empty($epg_id)) {
            return '';
        }

        $epg_url = $preset[EPG_JSON_SOURCE];
        hd_debug_print("EPG url '$epg_url'");

        hd_debug_print("Using id '{$preset[EPG_JSON_PRESET_ID]}' for preset '{$preset[EPG_JSON_PRESET_NAME]}'", true);
        $epg_url = str_replace(MACRO_PROVIDER, $preset[EPG_JSON_PRESET_ID], $epg_url);

        if (isset($preset[EPG_JSON_PRESET_DOMAINS], $preset[EPG_JSON_PRESET_DOMAIN])) {
            $domains = safe_get_value($preset, EPG_JSON_PRESET_DOMAINS);
            $domain = safe_get_value($preset, EPG_JSON_PRESET_DOMAIN);
            hd_debug_print("Using domain '$domain'", true);
            $epg_url = str_replace(MACRO_API_DOMAIN_ID, $domains[$domain], $epg_url);
        }

        $epg_url = str_replace(MACRO_TIMESTAMP, $day_start_ts, $epg_url);

        if (strpos($epg_url, MACRO_ID) !== false) {
            hd_debug_print("using ID: $epg_id", true);
            $epg_url = str_replace(MACRO_ID, $epg_id, $epg_url);
        }

        $cur_time = from_local_time_zone_offset($day_start_ts);
        $epg_date = gmdate('Y', $cur_time);
        $epg_url = str_replace(MACRO_YEAR, $epg_date, $epg_url);

        $epg_date = gmdate('m', $cur_time);
        $epg_url = str_replace(MACRO_MONTH, $epg_date, $epg_url);

        $epg_date = gmdate('d', $cur_time);
        $epg_url = str_replace(MACRO_DAY, $epg_date, $epg_url);

        $epg = str_replace(array('%28', '%29'), array('(', ')'), rawurlencode($epg_id));
        return str_replace(array(MACRO_EPG_ID, '#'), array($epg, '%23'), $epg_url);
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
        $day_end_ts = $day_start_ts + 86400;
        $day_epg = array();
        $day_items = array();

        try {
            $epg_ids = Default_Dune_Plugin::make_epg_ids($channel_row);
            if (empty($epg_ids)) {
                throw new Exception("No suitable EPG info defined for channel: {$channel_row[COLUMN_TITLE]}");
            }

            $provider = $this->plugin->get_active_provider();
            $selected_presets = $this->plugin->get_selected_json_sources();
            if (empty($selected_presets)) {
                throw new Exception("No EPG source selected");
            }

            hd_debug_print('EPG servers order: ' . implode(',', $selected_presets), true);
            foreach ($selected_presets as $id) {
                $config_preset = $this->plugin->get_config_preset($id);
                if (empty($config_preset)) {
                    hd_debug_print("EPG preset '$id' is not configured");
                    continue;
                }

                // the id map of a preset is its own: the next preset starts from the ids of the channel again
                $preset_epg_ids = $epg_ids;
                if (!empty($config_preset[CONFIG_EPG_ID_MAP])) {
                    if ($config_preset[CONFIG_EPG_ID_MAP] === 'id') {
                        $preset_epg_ids[COLUMN_EPG_ID] = $channel_row[COLUMN_CHANNEL_ID];
                    } else if (isset($channel_row[$config_preset[CONFIG_EPG_ID_MAP]])) {
                        $preset_epg_ids[COLUMN_EPG_ID] = $channel_row[$config_preset[CONFIG_EPG_ID_MAP]];
                    }
                }

                $cache_time = (int)$this->plugin->get_json_source_cache($id);
                if ($cache_time <= 0) {
                    $cache_time = 3;
                }
                $config_preset[EPG_JSON_PRESET_CACHE] = $cache_time;

                if (isset($config_preset[EPG_JSON_PRESET_DOMAINS])) {
                    $domain = $this->plugin->get_json_source_domain($id);
                    $config_preset[EPG_JSON_PRESET_DOMAIN] = empty($domain) ? current(array_keys($config_preset[EPG_JSON_PRESET_DOMAINS])) : $domain;
                }

                $epg_id = $this->check_and_update_epg_id($preset_epg_ids, $config_preset);
                if (empty($epg_id)) {
                    continue;
                }

                $epg_url = self::get_epg_url($config_preset, $day_start_ts, $epg_id);
                if (empty($epg_url)) {
                    hd_debug_print("EPG url for preset '{$config_preset['name']}' is not generated");
                    continue;
                }

                if (!empty($provider)) {
                    $epg_url = str_replace(MACRO_API, $provider->getApiUrl(), $epg_url);
                    $epg_url = $provider->replace_macros($epg_url);
                }

                hd_debug_print("EPG url: $epg_url");
                hd_debug_print("Try to load EPG ID: '$epg_id' for channel '{$channel_row[COLUMN_CHANNEL_ID]}' ({$channel_row[COLUMN_TITLE]})");

                $epg_cache_file = self::$cache_dir . Hashed_Array::hash($id) . '_' . Hashed_Array::hash($epg_url) . '.json';
                hd_debug_print("Check cache file: $epg_cache_file");
                $now = time();
                if (file_exists($epg_cache_file)) {
                    $mtime = filemtime($epg_cache_file);
                    $cache_expired_at = $mtime + $cache_time * 3600;
                } else {
                    hd_debug_print("Cache file '$epg_cache_file' not found");
                    $cache_expired_at = 0;
                }

                $all_epg = false;
                if ($cache_expired_at > $now) {
                    $all_epg = parse_json_file($epg_cache_file);
                    hd_debug_print("Loading all entries for EPG ID: '$epg_id' from file cache: $epg_cache_file");
                    if (!is_array($all_epg)) {
                        // a broken or cut cache file: fetch again instead of skipping the source until it expires
                        hd_debug_print("Broken cache file, fetch again: $epg_cache_file");
                        $cache_expired_at = 0;
                    }
                }

                if ($cache_expired_at <= $now) {
                    hd_debug_print("EPG cache $epg_cache_file expired " . ($now - $cache_expired_at) . " sec ago.");
                    safe_unlink($epg_cache_file);

                    hd_debug_print("Fetching EPG ID: '$epg_id' from server: $epg_url");
                    if (empty($config_preset[EPG_JSON_PARSER])) {
                        hd_debug_print('No EPG JSON parser preset found!');
                        continue;
                    }

                    $curl_wrapper = $this->plugin->setup_curl();
                    if (!empty($provider) && isset($config_preset[EPG_JSON_AUTH])) {
                        $opts[CURLOPT_HTTPHEADER] = array($provider->replace_macros($config_preset[EPG_JSON_AUTH], false));
                        $curl_wrapper->set_options($opts);
                    }

                    $content = $curl_wrapper->download_content($epg_url, Curl_Wrapper::RET_ARRAY);

                    if (empty($content)) {
                        hd_debug_print('Empty document returned.');
                        continue;
                    }

                    hd_debug_print('Parse EPG Description.');
                    $all_epg = self::parse_epg_json($content, $config_preset);

                    if (!empty($all_epg)) {
                        hd_debug_print("Save EPG ID: '$epg_id' to file cache $epg_cache_file");
                        // written aside and renamed: a reader never sees a half written file
                        $tmp_cache_file = "$epg_cache_file.tmp";
                        store_to_json_file($tmp_cache_file, $all_epg);
                        if (!rename($tmp_cache_file, $epg_cache_file)) {
                            safe_unlink($tmp_cache_file);
                        }
                    }
                }

                $counts = count($all_epg);
                if ($counts === 0) {
                    hd_debug_print("No EPG entries found for '$epg_url'");
                    continue;
                }

                hd_debug_print("Total $counts EPG entries loaded");

                $first_tm = key($all_epg);
                $last_tm = $all_epg[key(array_slice($all_epg, -1, 1, true))][PluginTvEpgProgram::end_tm_sec];
                if ($day_start_ts > $last_tm || $day_end_ts < $first_tm) {
                    $first = format_datetime('Y-m-d H:i', $first_tm);
                    $last = format_datetime('Y-m-d H:i', $last_tm);
                    hd_debug_print("Selected time is out of range. Available EPG time range: $first ($first_tm) - $last ($last_tm)");
                    continue;
                }

                if (LogSeverity::$is_debug) {
                    $date_start_l = format_datetime('Y-m-d H:i', $day_start_ts);
                    $date_end_l = format_datetime('Y-m-d H:i', $day_end_ts);
                    hd_debug_print("Fetch entries for from: $date_start_l to: $date_end_l");
                }

                // collect data only for selected day
                foreach ($all_epg as $program_start => $entry) {
                    if ($program_start < $day_start_ts && $entry[PluginTvEpgProgram::end_tm_sec] < $day_start_ts) continue;
                    if ($program_start >= $day_end_ts) break;

                    $day_items[$program_start] = $entry;
                }

                if (!empty($day_items)) {
                    $found_in = '[' . TR::load('setup_epg_cache_json') . "] - '$id'";
                    break;
                }
            }

            if (empty($day_items)) {
                throw new Exception(TR::load('err_no_epg_in_all_range'));
            }
        } catch (Exception $ex) {
            hd_debug_print($ex->getMessage());
            $day_epg['error'] = $ex->getMessage();
            $day_items = array();
        }

        $day_epg[PARAM_ITEMS] = $day_items;
        return $day_epg;
    }

    /**
     * Preset of the EPG server created by proiptv-epg-converter.
     * Such server provides channels_info.json with known epg ids and aliases.
     *
     * @param array $config_preset
     * @return bool
     */
    public static function is_proiptv_epg_preset($config_preset)
    {
        return isset($config_preset[EPG_JSON_SERVER])
            || (isset($config_preset[EPG_JSON_PRESET_NAME]) && $config_preset[EPG_JSON_PRESET_NAME] === 'proiptv');
    }

    /**
     * @param array $config_preset
     * @return string
     */
    protected static function get_channels_info_url($config_preset)
    {
        $channel_info_url = str_replace(MACRO_PROVIDER, $config_preset[EPG_JSON_PRESET_ID], $config_preset[EPG_JSON_SOURCE]);
        return substr($channel_info_url, 0, strlen($channel_info_url) - strlen(basename($channel_info_url))) . 'channels_info.json';
    }

    /**
     * @param array $config_preset
     * @return bool
     */
    public static function load_channels_info($config_preset)
    {
        if (!self::is_proiptv_epg_preset($config_preset)) {
            return false;
        }

        // different EPG servers can serve the same source id, so the info is stored by its url
        $channels_info_url = self::get_channels_info_url($config_preset);
        // a failed fetch is tried again after a short pause: the network may have been down for a moment
        if (!isset(self::$all_channels_info[$channels_info_url])
            || self::$all_channels_info[$channels_info_url]->expired < time()) {
            $curl_wrapper = Curl_Wrapper::getInstance();
            hd_debug_print("Fetching channels info from server: $channels_info_url");
            $ch_data = $curl_wrapper->download_content($channels_info_url,
                Curl_Wrapper::RET_ARRAY, Curl_Wrapper::USE_ETAG | Curl_Wrapper::CACHE_RESPONSE
            );

            self::$all_channels_info[$channels_info_url] = new ChannelInfo();
            self::$all_channels_info[$channels_info_url]->expired = time() + 300;

            if (!empty($ch_data)) {
                self::$all_channels_info[$channels_info_url]->valid = true;
                self::$all_channels_info[$channels_info_url]->info = $ch_data;
                self::$all_channels_info[$channels_info_url]->expired = time() + 4 * 3600;

                // aliases list does not repeat an epg id in lower case,
                // so a channel name equal to the epg id is found only by this map
                if (!empty($ch_data[COLUMN_EPG_ID])) {
                    $lower_ids = array();
                    foreach ($ch_data[COLUMN_EPG_ID] as $id) {
                        $lower_ids[to_lower($id)] = $id;
                    }
                    self::$all_channels_info[$channels_info_url]->lower_ids = $lower_ids;
                }
            }
        }

        return self::$all_channels_info[$channels_info_url]->valid;
    }

    /**
     * @param array $config_preset
     * @return array
     */
    public static function get_channels_info($config_preset)
    {
        $channels_info_url = self::get_channels_info_url($config_preset);
        if (isset(self::$all_channels_info[$channels_info_url]) && self::$all_channels_info[$channels_info_url]->valid) {
            return self::$all_channels_info[$channels_info_url]->info;
        }

        return array();
    }

    /**
     * Resolve the id of the channel known to the source: the id itself or,
     * when the playlist stores an alias, the mapped id. The id is resolved
     * the same way as for the EPG, but the source may know the channel
     * without serving an EPG program for it.
     *
     * @param array $epg_ids
     * @param array $config_preset
     * @return string
     */
    protected static function resolve_channel_id($epg_ids, $config_preset)
    {
        if (!self::load_channels_info($config_preset)) {
            return '';
        }

        $channels_info = self::get_channels_info($config_preset);
        $lower_ids = self::$all_channels_info[self::get_channels_info_url($config_preset)]->lower_ids;
        foreach (array(COLUMN_EPG_ID, COLUMN_TVG_NAME, COLUMN_NAME) as $col) {
            if (empty($epg_ids[$col])) continue;

            $alias = to_lower($epg_ids[$col]);
            hd_debug_print("Searching alias: '$alias'", true);
            if (isset($lower_ids[$alias])) {
                return $lower_ids[$alias];
            }

            if (isset($channels_info[COLUMN_EPG_ALIASES]) && array_key_exists($alias, $channels_info[COLUMN_EPG_ALIASES])) {
                return $channels_info[COLUMN_EPG_ALIASES][$alias];
            }
        }

        return '';
    }

    /**
     * Search picon for the channel in the picons_info node of channels_info.
     * A source may keep a picon for a channel without an EPG program.
     *
     * @param array $epg_ids
     * @param array $config_preset
     * @return string
     */
    public static function get_channel_picon($epg_ids, $config_preset)
    {
        if (!self::load_channels_info($config_preset)) {
            return '';
        }

        $picons_info = safe_get_value(self::get_channels_info($config_preset), COLUMN_PICONS_INFO);
        if (empty($picons_info)) {
            return '';
        }

        // the id itself or the mapped one, the resolution is the same as for the EPG
        $channel_id = self::resolve_channel_id($epg_ids, $config_preset);
        if (!empty($channel_id) && !empty($picons_info[$channel_id])) {
            return $picons_info[$channel_id];
        }

        // the source does not know the id, but the picon may still exist for the raw ids
        foreach (array(COLUMN_EPG_ID, COLUMN_TVG_NAME, COLUMN_NAME) as $col) {
            if (empty($epg_ids[$col])) continue;

            if (!empty($picons_info[$epg_ids[$col]])) {
                return $picons_info[$epg_ids[$col]];
            }
        }

        return '';
    }

    /**
     * @param array $epg_ids
     * @param array $config_preset
     * @return string
     */
    public function check_and_update_epg_id($epg_ids, $config_preset)
    {
        hd_debug_print(null, true);
        hd_debug_print("EPG ID's: " . json_format_unescaped($epg_ids), true);

        if (empty($epg_ids[COLUMN_EPG_ID])) {
            $epg_id = reset($epg_ids);
        } else {
            $epg_id = $epg_ids[COLUMN_EPG_ID];
        }

        if (!self::load_channels_info($config_preset)) {
            return $epg_id;
        }

        $channels_info = self::get_channels_info($config_preset);
        if (!empty($channels_info[COLUMN_EPG_ID]) && in_array_id($epg_id, $channels_info[COLUMN_EPG_ID])) {
            return $epg_id;
        }

        // this epg id is not known, try to find it in known ids and aliases (lower case)
        // channel info array contains alias as key and mapped epg id as value
        hd_debug_print("EPG ID '$epg_id' not found in known list", true);
        $mapped_id = self::resolve_channel_id($epg_ids, $config_preset);
        if (empty($mapped_id)) {
            hd_debug_print("No EPG id found in known aliases list", true);
            return '';
        }

        // the id is found in aliases but is absent from the epg_id list,
        // so the source does not serve an EPG program for this channel
        if (empty($channels_info[COLUMN_EPG_ID]) || !in_array_id($mapped_id, $channels_info[COLUMN_EPG_ID])) {
            hd_debug_print("EPG ID '$mapped_id' has no EPG program in the source", true);
            return '';
        }

        hd_debug_print("Mapped EPG ID: '$mapped_id'", true);
        return $mapped_id;
    }

    ///////////////////////////////////////////////////////////////////////////////
    /// protected methods

    /**
     * parse json epg response
     * @param array $ch_data
     * @param array $preset
     * @return array
     */
    protected static function parse_epg_json($ch_data, $preset)
    {
        $channel_epg = array();
        $parser_params = $preset[EPG_JSON_PARSER];
        hd_debug_print('parser params: ' . json_format_unescaped($parser_params), true);

        $param_epg_root = safe_get_value($parser_params, self::EPG_ROOT);
        $param_epg_start = safe_get_value($parser_params, self::EPG_START);
        $param_epg_end = safe_get_value($parser_params, self::EPG_END);
        $param_epg_name = safe_get_value($parser_params, self::EPG_NAME);
        $param_epg_desc = safe_get_value($parser_params, self::EPG_DESC);
        $param_epg_icon = safe_get_value($parser_params, self::EPG_ICON);
        $param_epg_time_format = safe_get_value($parser_params, self::EPG_TIME_FORMAT);
        $param_epg_timezone = safe_get_value($parser_params, self::EPG_TIMEZONE, 0);

        hd_debug_print("json epg root:    $param_epg_root", true);
        hd_debug_print("json start:       $param_epg_start", true);
        hd_debug_print("json end:         $param_epg_end", true);
        hd_debug_print("json title:       $param_epg_name", true);
        hd_debug_print("json desc:        $param_epg_desc", true);
        hd_debug_print("json icon:        $param_epg_icon", true);
        hd_debug_print("json time format: $param_epg_time_format", true);
        hd_debug_print("json timezone:    $param_epg_timezone", true);

        if (!empty($param_epg_root)) {
            foreach (explode('|', $param_epg_root) as $level) {
                $epg_root = trim($level, "[]");
                if (!isset($ch_data[$epg_root]) || !is_array($ch_data[$epg_root])) {
                    hd_debug_print("EPG root '$epg_root' not found in response");
                    return $channel_epg;
                }
                $ch_data = $ch_data[$epg_root];
            }
        }

        $time_format = '';
        if (!empty($param_epg_time_format)) {
            $time_format = str_replace(
                array(MACRO_YEAR, MACRO_MONTH, MACRO_DAY, MACRO_HOUR, MACRO_MIN),
                array('Y', 'm', 'd', 'H', 'i'),
                $param_epg_time_format);
        }
        $tz_offset = (int)$param_epg_timezone * 3600;

        $update_value = function (&$values, $v_name, &$entry, $e_name, $unescape = false, $default = '') {
            if (!isset($entry[$e_name])) {
                if (!is_null($default)) {
                    $values[$v_name] = $default;
                }
            } else {
                $values[$v_name] = $unescape ? unescape_entity_string($entry[$e_name]) : $entry[$e_name];
                unset($entry[$e_name]);
            }
        };

        // collect all program that starts after day start and before day end
        $has_open_end = false;
        foreach ($ch_data as $entry) {
            if (!is_array($entry) || !isset($entry[$param_epg_start])) {
                continue;
            }
            // formatted time must be parsed as string, int cast would leave only the leading number
            $program_start = self::parse_epg_time($entry[$param_epg_start], $time_format, $tz_offset);
            unset($entry[$param_epg_start]);
            if ($program_start === false) {
                continue;
            }

            $program_end = -1;
            if (!empty($param_epg_end) && isset($entry[$param_epg_end])) {
                $end = self::parse_epg_time($entry[$param_epg_end], $time_format, $tz_offset);
                if ($end !== false) {
                    $program_end = $end;
                }
                unset($entry[$param_epg_end]);
            }

            $values = array();
            if ($program_end === -1) {
                // set below from the next programme: the entries may be unsorted, and the next one with
                // an end of its own is not the one this end has to come from
                $values[PluginTvEpgProgram::end_tm_sec] = null;
                $has_open_end = true;
            } else {
                $values[PluginTvEpgProgram::end_tm_sec] = $program_end;
            }

            $update_value($values, PluginTvEpgProgram::name, $entry, $param_epg_name, true, 'no name');
            $update_value($values, PluginTvEpgProgram::description, $entry, $param_epg_desc, true, 'no name');
            $update_value($values, PluginTvEpgProgram::icon_url, $entry, $param_epg_icon, false, null);
            $channel_epg[$program_start] = $values;
        }

        ksort($channel_epg, SORT_NUMERIC);

        if ($has_open_end) {
            $starts = array_keys($channel_epg);
            foreach ($starts as $i => $start) {
                if (is_null($channel_epg[$start][PluginTvEpgProgram::end_tm_sec])) {
                    // the start of the next programme, a fake hour for the last one
                    $channel_epg[$start][PluginTvEpgProgram::end_tm_sec] = isset($starts[$i + 1]) ? $starts[$i + 1] : $start + 3600;
                }
            }
        }

        return $channel_epg;
    }

    /**
     * @param string|int $value unix timestamp or time in $time_format
     * @param string $time_format date_parse_from_format() format, empty if value is timestamp
     * @param int $tz_offset offset of the formatted time from UTC in seconds
     * @return int|false
     */
    protected static function parse_epg_time($value, $time_format, $tz_offset)
    {
        if (empty($time_format)) {
            return (int)$value - $tz_offset;
        }

        $tm = date_parse_from_format($time_format, $value);
        if (!empty($tm['error_count']) || $tm['year'] === false) {
            return false;
        }

        return gmmktime((int)$tm['hour'], (int)$tm['minute'], (int)$tm['second'], $tm['month'], $tm['day'], $tm['year']) - $tz_offset;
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

        self::$all_channels_info = array();
        $files = self::$cache_dir . (empty($hash) ? '*.json' : "$hash*.json");
        hd_debug_print("clear cache files: $files");
        array_map('unlink', glob($files));
        clearstatcache();
    }

    /**
     * Remove cached json files older than a given number of days
     *
     * @param int $max_age_days
     * @return void
     */
    public static function clear_old_epg_files($max_age_days)
    {
        if (empty(self::$cache_dir)) {
            return;
        }

        $expired_time = time() - $max_age_days * 86400;
        $removed = 0;
        foreach (glob(self::$cache_dir . '*.json') as $file) {
            if (filemtime($file) < $expired_time && unlink($file)) {
                $removed++;
            }
        }

        if ($removed) {
            hd_debug_print("Removed $removed json cache file(s) older than $max_age_days day(s)");
            clearstatcache();
        }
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
        hd_print('Json cache folder:       ' . self::$cache_dir);
        hd_print('Storage space:           ' . HD::get_storage_size(self::$cache_dir));
    }
}
