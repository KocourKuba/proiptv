<?php
/**
 * The MIT License (MIT)
 *
 * @Author: sharky72 (https://github.com/KocourKuba)
 * Original code from DUNE HD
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

require_once 'tr.php';
require_once 'mediaurl.php';
require_once 'control_factory_ext.php';
require_once 'default_archive.php';
require_once 'catchup_params.php';
require_once 'named_storage.php';
require_once 'plugin_api/api_default.php';
require_once 'm3u/M3uParser.php';
require_once 'm3u/M3uTags.php';
require_once 'lib/dune_default_ui_parameters.php';
require_once 'lib/epg/epg_manager_json.php';
require_once 'lib/epg/epg_manager_xmltv.php';
require_once 'lib/perf_collector.php';
require_once 'lib/vod/vod_context.php';
require_once 'lib/smb_tree.php';
require_once 'lib/epfs/rows_factory.php';

class Default_Dune_Plugin extends Dune_Default_UI_Parameters implements DunePlugin
{
    const CONFIG_URL = 'https://iptv.proiptv.info/config/providers';
    // EPG description parser published on the server, %d is DESC_PARSER_API.
    // Not .php: the server would execute it instead of returning the source
    const DESC_PARSER_URL = 'https://iptv.proiptv.info/config/desc_parser_%d.txt';
    // must match Desc_Parser::API, the plugin never loads a parser of another level
    const DESC_PARSER_API = 1;
    const DESC_PARSER_END = '// end of Desc_Parser';
    // downloaded parser is checked for an update once a day, after a failed download again in 12 hours
    const DESC_PARSER_CACHE_TTL = 86400;
    const DESC_PARSER_RETRY_TTL = 43200;
    const ARCHIVE_URL_PREFIX = 'https://iptv.proiptv.info/res';
    const ARCHIVE_ID = 'common';
    const PARSE_CONFIG = "%s_parse_config.json";
    const MEDIA_INFO_LOG_LINES = 20;
    const STREAMS_CHECK_FILE = 'streams_check.log';
    // id prefix of the epfs file that shows a media library in the TV section, see make_vod_epf_id()
    const VOD_EPF_PREFIX = 'vod_lib_';
    // period of a screen timer while an xmltv source is indexed, see is_indexing_poll_needed()
    const INDEXING_POLL_MS = 3000;
    // search result dialog of the classic TV screens, see do_search(): channels per page (UP/DOWN past an edge
    // turn pages), control name prefix of a channel button (+ index of the channel in the result) and the param of
    // the page turn
    const SEARCH_CHANNELS_PER_PAGE = 10;
    const CONTROL_SEARCH_CHANNEL = 'search_channel_';
    const PARAM_SEARCH_PAGE_DIR = 'search_page_dir';
    const PARAM_SEARCH_TEXT = 'search_text';
    const PARAM_SEARCH_BY_PAGE = 'search_by_page';
    // channel icon before the name in the search result dialog, fits the 44 px button
    const SEARCH_ICON_WIDTH = 60;
    const SEARCH_ICON_HEIGHT = 40;

    /**
     * @var Starnet_Tv
     */
    public $iptv;

    /**
     * @var vod_standard
     */
    public $vod;

    /**
     * @var Vod_Context[] playlist id => VOD context, see get_vod_context()
     */
    protected $vod_contexts = array();

    /**
     * Timer ticks left after the last indexing lock is gone, see is_indexing_poll_needed()
     *
     * @var int
     */
    protected $indexing_poll_grace = 0;

    /**
     * Selected VOD context, $vod is its VOD class
     *
     * @var Vod_Context|null
     */
    protected $vod_context;

    /**
     * Screens created by vod_standard::init_vod_screens()
     *
     * @var string[]
     */
    protected static $vod_screen_ids = array(
        Starnet_Vod_Favorites_Screen::ID,
        Starnet_Vod_History_Screen::ID,
        Starnet_Vod_Category_List_Screen::ID,
        Starnet_Vod_Catalog_Screen::ID,
        Starnet_Vod_Movie_List_Screen::ID,
        Starnet_Vod_List_Screen::ID,
        Starnet_Vod_Movie_Screen::ID,
        Starnet_Vod_Movie_Card_Screen::ID,
        Starnet_Vod_Seasons_List_Screen::ID,
        Starnet_Vod_Series_List_Screen::ID,
        Starnet_Vod_Search_Screen::ID,
        Starnet_Vod_Filter_Screen::ID,
    );

    /**
     * @var Hashed_Array<string, api_default>
     */
    public static $providers;

    /**
     * @var Hashed_Array
     */
    public $epg_json_presets;

    /**
     * @var Hashed_Array
     */
    public $epg_xmltv_presets;

    /**
     * @var Hashed_Array
     */
    public static $image_libs;

    /**
     * @var M3uParser
     */
    public static $iptv_m3u_parser;

    /**
     * @var bool
     */
    protected $vod_enabled = false;

    /**
     * @var bool
     */
    protected $inited = false;

    /**
     * @var bool
     */
    protected $channels_loaded = false;

    /**
     * @var bool the last load_channels() of this process has failed
     */
    protected $channels_load_failed = false;

    /**
     * @var string
     */
    private $default_channel_icon_classic = DEFAULT_CHANNEL_ICON_PATH;

    /**
     * @var string
     */
    private $default_channel_icon_newui = DEFAULT_CHANNEL_ICON_PATH;

    /**
     * enabled picons sources in priority order
     * @var array
     */
    private $picons_sources = array(PLAYLIST_PICONS);

    /**
     * @var bool
     */
    private $delay_load_picons = false;

    /**
     * @var Epg_Manager_Xmltv
     */
    protected $xmltv_epg_manager;

    /**
     * @var Epg_Manager_Json
     */
    protected $json_epg_manager;

    /**
     * @var api_default
     */
    protected $active_provider;

    /**
     * extended epg of the last get_day_epg call, program start => ext params
     * @var array
     */
    protected $day_ext_epg = array();

    /**
     * last stream requested by the player: channel_id, archive_tm, start
     * @var array
     */
    protected $tv_playback = array();

    private $internet_status = -2;
    private $opexec_id = -1;

    /**
     * @var array the last result of do_search(): search text => found channel rows, for the page turns of its dialog
     */
    private $tv_search_found = array();

    ///////////////////////////////////////////////////////////////////////////
    // DunePlugin implementations

    /**
     * @override DunePlugin
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        // a VOD screen works with the VOD context of the playlist from its media url,
        // the handler is registered with the VOD context, see get_screen_by_id()
        $epf_playlist_id = null;
        if (isset($user_input->handler_id)) {
            foreach (self::$vod_screen_ids as $screen_id) {
                if ($user_input->handler_id !== $screen_id . '_handler') continue;

                $url_str = isset($user_input->parent_media_url) ? $user_input->parent_media_url
                    : safe_get_value($user_input, 'selected_media_url');
                if (empty($url_str) && isset($user_input->folder_key)) {
                    // plugin_rows_info_update has only folder_key: '<plugin name>:<media url of the folder>'
                    $pos = strpos($user_input->folder_key, ':');
                    if ($pos !== false) {
                        $url_str = substr($user_input->folder_key, $pos + 1);
                    }
                }
                // an action of a gcomps screen can bring the playlist itself
                $playlist_id = safe_get_value($user_input, PARAM_PLAYLIST_ID);
                if (empty($playlist_id) && !empty($url_str)) {
                    // the TV section shows the media library by its own epfs file, the url is the epfs id
                    $playlist_id = self::get_vod_epf_playlist_id($url_str);
                    if (is_null($playlist_id)) {
                        $playlist_id = safe_get_value(MediaURL::decode($url_str), PARAM_PLAYLIST_ID);
                    } else if ($screen_id === Starnet_Vod_Catalog_Screen::ID
                        && safe_get_value($user_input, 'control_id') === GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE) {
                        // the saved catalog is shown by the strip: the first info request of the pane
                        $epf_playlist_id = $playlist_id;
                    }
                }
                $this->select_vod_playlist($playlist_id);
                break;
            }
        }

        $this->vod_local_changed = false;
        $result = User_Input_Handler_Registry::get_instance()->handle_user_input($user_input, $plugin_cookies);

        if ($this->vod_local_changed) {
            // the favorites or the history have changed on any screen (the card, a list, the search): the catalog of
            // the media library in the strip loads its local rows again, the reply of the screen runs after it.
            // The catalog screen clears the flag when it has done it itself
            $this->vod_local_changed = false;
            $catalog = Starnet_Epfs_Handler::is_vod_strip_supported() && !empty(Vod_Context::$selected_playlist_id)
                ? User_Input_Handler_Registry::get_instance()->get_registered_handler(Starnet_Vod_Catalog_Screen::ID) : null;
            if ($catalog instanceof Starnet_Vod_Catalog_Screen) {
                $result = $catalog->make_local_rows_action(self::make_vod_epf_id(Vod_Context::$selected_playlist_id),
                    $plugin_cookies, array(), $result);
            }
        }

        if (!is_null($epf_playlist_id)) {
            // only queued: the provider is not asked while the shell waits for this reply
            Starnet_Epfs_Handler::queue_vod_epf_refresh($epf_playlist_id);
        }

        return $result;
    }

    /**
     * @override DunePlugin
     * @param string $media_url_str
     * @param object $plugin_cookies
     * @return array|null
     * @throws Exception
     */
    public function get_folder_view($media_url_str, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        $media_url = MediaURL::decode($media_url_str);
        return $this->get_screen_by_url($media_url)->get_folder_view($media_url, $plugin_cookies);
    }

    /**
     * Called by the firmware instead of get_folder_view() when it has a selection state
     * of the folder to restore (a rows folder is reloaded). A screen without
     * get_folder_view_v2() gets the plain get_folder_view()
     *
     * @param string $media_url_str
     * @param string $sel_state
     * @param object $plugin_cookies
     * @return array|null
     * @throws Exception
     */
    public function get_folder_view_v2($media_url_str, $sel_state, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        $media_url = MediaURL::decode($media_url_str);
        $screen = $this->get_screen_by_url($media_url);
        if (method_exists($screen, 'get_folder_view_v2')) {
            return $screen->get_folder_view_v2($media_url, $sel_state, $plugin_cookies);
        }

        return $screen->get_folder_view($media_url, $plugin_cookies);
    }

    /**
     * r25+: rows of a rows folder that were given as loading placeholders
     *
     * @param string $media_url_str
     * @param array $row_ids
     * @return array
     * @throws Exception
     */
    public function get_folder_rows($media_url_str, $row_ids)
    {
        hd_debug_print(null, true);

        $epf_playlist_id = self::get_vod_epf_playlist_id($media_url_str);
        if (!is_null($epf_playlist_id)) {
            // lazy rows of the media library epfs of the TV section: the catalog screen and the VOD context
            // of the playlist this epfs shows
            $selected = $this->select_vod_playlist($epf_playlist_id);
            $media_url = MediaURL::decode(Starnet_Vod_Category_List_Screen::make_group_media_url_str(VOD_GROUP_ID));
            /** @var Starnet_Vod_Catalog_Screen $screen */
            $screen = $this->get_screen_by_id(Starnet_Vod_Catalog_Screen::ID);
            if (!$selected) {
                // the VOD context selected before would answer with the rows of another library
                return $screen->get_failed_folder_rows($row_ids);
            }
        } else {
            $media_url = MediaURL::decode($media_url_str);
            $screen = $this->get_screen_by_url($media_url);
        }

        if (method_exists($screen, 'get_folder_rows')) {
            return $screen->get_folder_rows($media_url, $row_ids);
        }

        // every asked id needs a row, otherwise the shell asks again endlessly
        $rows = array();
        foreach ($row_ids as $id) {
            $rows[] = Rows_Factory::empty_reply_row((string)$id);
        }
        return array(PluginFolderRows::rows => $rows);
    }

    /**
     * @override DunePlugin
     * @param string $media_url_str
     * @param object $plugin_cookies
     * @return array|null
     * @throws Exception
     */
    public function get_next_folder_view($media_url_str, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $media_url = MediaURL::decode($media_url_str);

        return $this->get_screen_by_url($media_url)->get_next_folder_view($media_url, $plugin_cookies);
    }

    /**
     * @override DunePlugin
     * @param string $media_url_str
     * @param int $from_ndx
     * @param object $plugin_cookies
     * @return array
     * @throws Exception
     */
    public function get_regular_folder_items($media_url_str, $from_ndx, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $media_url = MediaURL::decode($media_url_str);

        return $this->get_screen_by_url($media_url)->get_folder_range($media_url, $from_ndx, $plugin_cookies);
    }

    /**
     * @override DunePlugin
     * @param string $media_url_str
     * @param object $plugin_cookies
     * @return array
     * @throws Exception
     */
    public function get_tv_info($media_url_str, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        if (is_null($this->iptv)) {
            hd_debug_print('TV is not supported');
            print_backtrace();
            throw new Exception('TV is not supported');
        }

        return $this->iptv->get_tv_info(MediaURL::decode($media_url_str));
    }

    /**
     * @override DunePlugin
     * @param string $media_url
     * @param object $plugin_cookies
     * @return string
     * @throws Exception
     */
    public function get_tv_stream_url($media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        if (is_null($this->iptv)) {
            hd_debug_print('TV is not supported');
            print_backtrace();
            throw new Exception('TV is not supported');
        }

        return $this->iptv->get_tv_stream_url($media_url, $plugin_cookies);
    }

    /**
     * @override DunePlugin
     * @param string $channel_id
     * @param int $archive_tm_sec
     * @param string $protect_code
     * @param object $plugin_cookies
     * @return string
     * @throws Exception
     */
    public function get_tv_playback_url($channel_id, $archive_tm_sec, $protect_code, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        if (is_null($this->iptv)) {
            hd_debug_print('TV is not supported');
            print_backtrace();
            throw new Exception('TV is not supported');
        }

        try {
            if (!$this->is_channels_loaded()) {
                throw new Exception('Channels not loaded!');
            }

            $pass_sex = $this->get_parameter(PARAM_ADULT_PASSWORD);
            $channel_row = $this->get_channel_info($channel_id);
            if (empty($channel_row)) {
                throw new Exception('Unknown channel');
            }

            // do not store adult channels to history
            $is_adult = !empty($channel_row[COLUMN_ADULT]) || $this->get_group_adult($channel_row[COLUMN_GROUP_ID]) !== 0;
            if (!$is_adult) {
                $now = $channel_row[COLUMN_ARCHIVE] > 0 ? time() : 0;
                $this->push_tv_history($channel_id, ($archive_tm_sec !== -1 ? $archive_tm_sec : $now));
            } else if (!empty($pass_sex) && $protect_code !== $pass_sex) {
                throw new Exception("Wrong adult password: $protect_code");
            }

            $url = $this->generate_stream_url($channel_row, $archive_tm_sec);
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
            $url = '';
        }

        $this->set_parameter(PARAM_LAST_PLAYLIST, $this->get_active_playlist_id());

        $this->tv_playback = array(
            PARAM_CHANNEL_ID => (string)$channel_id,
            PARAM_ARCHIVE_TM => (int)$archive_tm_sec,
            'start' => time(),
        );

        hd_debug_print("Playback URL: $url", true);
        return $url;
    }

    /**
     * @override DunePlugin
     * @param string $channel_id
     * @param int $day_start_tm_sec timestamp in local TZ
     * @param object $plugin_cookies
     * @return array
     */
    public function get_day_epg($channel_id, $day_start_tm_sec, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        $day_epg = array();
        $this->day_ext_epg = array();
        $this->last_epg_source = '';
        try {
            if (is_null($this->iptv)) {
                hd_debug_print('TV is not supported');
                print_backtrace();
                throw new Exception('TV is not supported');
            }

            if (is_null($channel_id)) {
                throw new Exception('Unknown channel id');
            }

            // get channel by hash
            $channel_row = $this->get_channel_info($channel_id);
            if (empty($channel_row)) {
                throw new Exception('Unknown channel');
            }

            $time_shift =  $channel_row[COLUMN_TIMESHIFT] * 3600 + $channel_row[COLUMN_EPG_SHIFT];
            // Calculate day start based on playlist and channel time shift
            // correct day start to local timezone
            $utc_day_start_tm_sec = from_local_time_zone_offset($day_start_tm_sec + $time_shift);

            if (LogSeverity::$is_debug) {
                hd_debug_print("Day_start: $day_start_tm_sec ("
                    . format_datetime('Y-m-d H:i', $day_start_tm_sec) . ') TZ offset: '
                    . get_local_time_zone_offset() / 3600);

                hd_debug_print("Shifted day_start: $utc_day_start_tm_sec ("
                    . format_datetime('Y-m-d H:i', $utc_day_start_tm_sec) . ') TZ offset: '
                    . get_local_time_zone_offset() / 3600);
            }

            $channel_picon = $this->get_channel_picon($channel_row, true);

            $engine = $this->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
            if ($engine === ENGINE_JSON) {
                $day_epg_items = $this->json_epg_manager->get_day_epg_items($channel_row, $utc_day_start_tm_sec, $this->last_epg_source);
            } else if ($engine === ENGINE_XMLTV) {
                $day_epg_items = $this->xmltv_epg_manager->get_day_epg_items($channel_row, $utc_day_start_tm_sec, $this->last_epg_source);
            } else if ($engine === ENGINE_COMBINED) {
                $day_epg_items = $this->json_epg_manager->get_day_epg_items($channel_row, $utc_day_start_tm_sec, $this->last_epg_source);
                if (empty($day_epg_items[PARAM_ITEMS])) {
                    $day_epg_items = $this->xmltv_epg_manager->get_day_epg_items($channel_row, $utc_day_start_tm_sec, $this->last_epg_source);
                }
            } else {
                $day_epg[] = array(
                    PluginTvEpgProgram::start_tm_sec => $utc_day_start_tm_sec,
                    PluginTvEpgProgram::end_tm_sec => $utc_day_start_tm_sec + 86400,
                    PluginTvEpgProgram::name => TR::load('epg_not_exist'),
                    PluginTvEpgProgram::description => "Unknown EPG engine"
                );
                return $day_epg;
            }

            hd_debug_print(json_format_unescaped($day_epg_items));
            if (isset($day_epg_items['error'])) {
                $day_epg[] = array(
                    PluginTvEpgProgram::start_tm_sec => $utc_day_start_tm_sec,
                    PluginTvEpgProgram::end_tm_sec => $utc_day_start_tm_sec + 86400,
                    PluginTvEpgProgram::name => TR::load('epg_not_exist'),
                    PluginTvEpgProgram::description => $day_epg_items['error']
                );
                return $day_epg;
            }

            if (empty($day_epg_items[PARAM_ITEMS])) {
                foreach ($this->getFakeEpg($channel_row, $utc_day_start_tm_sec) as $start => $item) {
                    $day_epg[] = array(
                        PluginTvEpgProgram::start_tm_sec => $start - $time_shift,
                        PluginTvEpgProgram::end_tm_sec => $item[PluginTvEpgProgram::end_tm_sec] - $time_shift,
                        PluginTvEpgProgram::name => $item[PluginTvEpgProgram::name],
                        PluginTvEpgProgram::description => $item[PluginTvEpgProgram::description]
                    );
                }

                if (empty($day_epg)) {
                    $day_epg[] = array(
                        PluginTvEpgProgram::start_tm_sec => $utc_day_start_tm_sec,
                        PluginTvEpgProgram::end_tm_sec => $utc_day_start_tm_sec + 86400,
                        PluginTvEpgProgram::name => TR::load('epg_not_exist'),
                        PluginTvEpgProgram::description => TR::load('epg_not_exist')
                    );
                }

                return $day_epg;
            }

            $show_ext_epg = $this->is_ext_epg_enabled();

            foreach (self::check_epg_intervals($day_epg_items[PARAM_ITEMS]) as $start => $item) {
                if (!isset($item[PluginTvEpgProgram::end_tm_sec], $item[PluginTvEpgProgram::name], $item[PluginTvEpgProgram::description])) {
                    hd_debug_print('malformed epg data: ' . json_format_unescaped($item));
                    continue;
                }

                // calculate program start and end based on total time shift
                $tm_start = (int)$start - $time_shift;
                $tm_end = (int)$item[PluginTvEpgProgram::end_tm_sec] - $time_shift;
                $name = $item[PluginTvEpgProgram::name];
                $desc = $item[PluginTvEpgProgram::description];
                $icon = empty($item[PluginTvEpgProgram::icon_url]) ? $channel_picon : $item[PluginTvEpgProgram::icon_url];

                $ext_params = array_map(function ($v) {
                    return $v;
                }, Desc_Parser::reformat($name, $desc, $icon));

                $day_epg_item = array(
                    PluginTvEpgProgram::start_tm_sec => $tm_start,
                    PluginTvEpgProgram::end_tm_sec => $tm_end,
                    PluginTvEpgProgram::name => $name,
                    PluginTvEpgProgram::description => $ext_params[PluginTvExtEpgProgram::desc]
                );

                if (LogSeverity::$is_debug && !$show_ext_epg) {
                    $str_start = format_datetime('m-d H:i', $tm_start);
                    $str_end = format_datetime('m-d H:i', $tm_end);
                    hd_debug_print("$str_start ($tm_start) - $str_end ($tm_end) $name", true);
                }

                $day_epg[] = $day_epg_item;
                // xmltv tags (credits, images) are kept for the fields the description parser did not find
                $this->day_ext_epg[$tm_start] = $ext_params + $item;

                if ($show_ext_epg && !in_array_id($channel_id, Epg_Manager_Xmltv::get_delayed_epg())) {
                    $ext_epg[$tm_start] = $ext_params;
                }

                if (LogSeverity::$is_debug) {
                    $str_start = format_datetime('m-d H:i', $tm_start);
                    $str_end = format_datetime('m-d H:i', $tm_end);
                    $to_debug = $show_ext_epg ? json_format_unescaped($ext_params) : $name;
                    hd_debug_print("$str_start ($tm_start) - $str_end ($tm_end) : $to_debug");
                }
            }

            if (!empty($day_epg) && !empty($ext_epg)) {
                $playlist_id = $this->get_active_playlist_id();
                $dir = getenv('FS_PREFIX') . '/tmp/ext_epg';
                if (!empty($playlist_id) && create_path($dir)) {
                    $filename = sprintf('%s-%s-%s.json', $playlist_id, Hashed_Array::hash($channel_id), strftime('%Y-%m-%d', $day_start_tm_sec));
                    hd_debug_print("save ext_epg to: $filename");
                    $tmp_file = get_temp_path($filename);
                    if (file_put_contents($tmp_file, json_encode($ext_epg)) && file_exists($tmp_file)) {
                        safe_unlink("$dir/$filename");
                        rename($tmp_file, "$dir/$filename");
                    }
                }
            }
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
        }

        return $day_epg;
    }

    /**
     * @override DunePlugin
     * @param string $op_type
     * @param string $channel_id
     * @param object $plugin_cookies
     * @return array
     */
    public function change_tv_favorites($op_type, $channel_id, &$plugin_cookies = null)
    {
        hd_debug_print(null, true);

        if (is_null($this->iptv)) {
            hd_debug_print('TV is not supported');
            print_backtrace();
            return array();
        }

        $fav_id = $this->get_fav_id();
        hd_debug_print(null, true);

        switch ($op_type) {
            case PLUGIN_FAVORITES_OP_ADD:
                hd_debug_print("Add channel $channel_id to favorites", true);
                $this->change_channels_order($fav_id, $channel_id, false);
                break;

            case PLUGIN_FAVORITES_OP_REMOVE:
                hd_debug_print("Remove channel $channel_id from favorites", true);
                $this->change_channels_order($fav_id, $channel_id, true);
                break;

            case ACTION_ITEM_UP:
            case PLUGIN_FAVORITES_OP_MOVE_UP:
                $this->arrange_channels_order_rows($fav_id, $channel_id, Ordered_Array::UP);
                break;

            case ACTION_ITEM_DOWN:
            case PLUGIN_FAVORITES_OP_MOVE_DOWN:
                $this->arrange_channels_order_rows($fav_id, $channel_id, Ordered_Array::DOWN);
                break;

            case ACTION_ITEM_TOP:
                $this->arrange_channels_order_rows($fav_id, $channel_id, Ordered_Array::TOP);
                break;

            case ACTION_ITEM_BOTTOM:
                $this->arrange_channels_order_rows($fav_id, $channel_id, Ordered_Array::BOTTOM);
                break;

            case ACTION_ITEMS_CLEAR:
                hd_debug_print('Clear favorites', true);
                $this->remove_channels_order($fav_id);
                break;
        }

        if (is_playback_playing()) {
            return Action_Factory::invalidate_folders(array(), null, true);
        }

        return null;
    }

    /**
     * @override DunePlugin
     * @param string $media_url
     * @param object $plugin_cookies
     * @return array|null
     * @throws Exception
     */
    public function get_vod_info($media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print('VOD is not supported');

        print_backtrace();
        throw new Exception('VOD is not supported');
    }

    /**
     * @override DunePlugin
     * @param string $media_url
     * @param object $plugin_cookies
     * @return string|null
     * @throws Exception
     */
    public function get_vod_stream_url($media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        if (!$this->ensure_vod_context()) {
            print_backtrace();
            throw new Exception('VOD is not supported');
        }

        return $this->vod->get_vod_stream_url($media_url, $plugin_cookies);
    }

    ////////////////////////////////////////////////////////////////////////////
    /// Main methods

    /**
     * @return bool
     */
    public function is_channels_loaded()
    {
        return $this->channels_loaded;
    }

    /**
     * The last load_channels() of this process has failed: the playlist is not loaded again for the epfs rebuild
     *
     * @return bool
     */
    public function is_channels_load_failed()
    {
        return $this->channels_load_failed;
    }

    /**
     * @return bool
     */
    public function reset_channels_loaded()
    {
        return $this->channels_loaded = false;
    }

    /**
     * @param bool $force
     * @return void
     */
    public function init_plugin($force = false)
    {
        hd_debug_print(null, true);
        hd_debug_print('force: ' . var_export($force, true), true);

        if (!$force && $this->inited) {
            return;
        }

        // screens call init_plugin() directly when a fresh php process is started without
        // passing the entry handler - without the providers config epg_json_presets stays null.
        // Both are no-op if already loaded.
        $this->init_providers_config();
        $this->init_desc_parser();

        $this->active_provider = null;
        self::$iptv_m3u_parser = new M3uParser();
        $this->init_parameters();

        $this->xmltv_epg_manager = new Epg_Manager_Xmltv();
        $this->json_epg_manager = new Epg_Manager_Json($this);

        $this->reset_playlist_db();
        $this->upgrade_epg_cache_dirs();
        $this->init_epg_cache_dir();
        $this->init_json_cache_dir();
        Epg_Manager_Xmltv::clear_old_epg_files(EPG_CACHE_MAX_AGE_DAYS);
        Epg_Manager_Json::clear_old_epg_files(EPG_CACHE_MAX_AGE_DAYS);

        $this->load_epg_json_servers();
        $this->update_all_json_source($this->epg_json_presets);

        $this->inited = true;

        hd_print_separator();
        hd_print('Auto resume enabled:     ' . $this->get_parameter(PARAM_AUTO_RESUME, SwitchOnOff::off));
        hd_print('Auto play enabled:       ' . $this->get_parameter(PARAM_AUTO_PLAY, SwitchOnOff::off));
        hd_print_separator();

        hd_debug_print('Init plugin done!');
    }

    /**
     * @return bool
     */
    public function is_plugin_inited()
    {
        return $this->inited;
    }

    /**
     * @param string $channel_id
     * @param int $program_ts
     * @return mixed|null
     */
    public function get_epg_info($channel_id, $program_ts = -1)
    {
        hd_debug_print(null, true);

        $program_ts = ($program_ts > 0 ? $program_ts : time());
        $program_ts_str = format_datetime('Y-m-d H:i', $program_ts);
        hd_debug_print("channel ID: $channel_id at time $program_ts_str ($program_ts)", true);
        $day_start_ts = strtotime(format_datetime('Y-m-d', $program_ts) . ' UTC');
        $day_epg = $this->get_day_epg($channel_id, $day_start_ts, $plugin_cookies);
        $info = array();
        if (empty($day_epg)) {
            hd_debug_print("No entries found for channel $channel_id");
        } else {
            $not_found = true;
            foreach ($day_epg as $item) {
                if ($program_ts >= $item[PluginTvEpgProgram::start_tm_sec] && $program_ts < $item[PluginTvEpgProgram::end_tm_sec]) {
                    $not_found = false;
                    $info = $item;
                    break;
                }
            }

            if ($not_found) {
                hd_debug_print('No entries in range for selected time in ' . count($day_epg) . ' entries');
            }
        }

        $info[PluginTvEpgProgram::ext_id] = $channel_id;
        return $info;
    }

    /**
     * Extended epg of the programs returned by the last get_day_epg call
     *
     * @return array program start => ext params
     */
    public function get_day_ext_epg()
    {
        return $this->day_ext_epg;
    }

    /**
     * Last stream requested by the player
     *
     * @return array channel_id, archive_tm (-1 for live), start (time of request)
     */
    public function get_tv_playback()
    {
        return $this->tv_playback;
    }

    /**
     * Loads providers configuration. Shown once per load: if the config contains
     * a non-empty plugin_config/server_message, returns the message dialog that runs $post_action on OK.
     *
     * @param array|null $post_action action to continue with after the message is closed
     * @return array|null
     */
    public function init_providers_config($post_action = null)
    {
        if (!is_null(self::$providers) && !self::$providers->is_empty()) {
            return null;
        }

        // 1. Check local debug version
        // 2. Try to download from web release version
        // 3. Check previously downloaded web release version
        // 4. Check preinstalled version
        // 5. Houston we have a problem
        if (HD::get_manifest_info_value('debug')) {
            $tmp_file = get_install_path('providers_debug.json');
            if (file_exists($tmp_file)) {
                hd_debug_print("Load debug providers configuration: $tmp_file");
                $jsonArray = parse_json_file($tmp_file);
            }
        }

        if (empty($jsonArray)) {
            $name = 'providers_' . HD::get_manifest_info_value('app_base_version') . '.json';
            $tmp_file = get_data_path($name);
            $serial = get_serial_number();
            if (empty($serial)) {
                hd_debug_print('Unable to get DUNE serial.');
                $serial = 'XXXX';
            }
            $ver = HD::get_manifest_info_value('app_version');
            $model = get_product_id();
            $firmware = get_raw_firmware_version();
            $config_url = sprintf('%s?ver=%s&model=%s&firmware=%s&serial=%s', self::CONFIG_URL, $ver, $model, $firmware, $serial);
            $jsonArray = Curl_Wrapper::getInstance()->download_content($config_url, Curl_Wrapper::RET_ARRAY);
            if (empty($jsonArray) || !isset($jsonArray['providers'])) {
                if (file_exists($tmp_file)) {
                    hd_debug_print('Load actual providers configuration');
                    $jsonArray = parse_json_file($tmp_file);
                } else if (file_exists($tmp_file = get_install_path($name))) {
                    hd_debug_print('Load installed providers configuration');
                    $jsonArray = parse_json_file($tmp_file);
                }
            } else {
                store_to_json_file($tmp_file, $jsonArray);
            }
        }

        self::$image_libs = new Hashed_Array();
        foreach ($jsonArray['plugin_config']['image_libs'] as $key => $value) {
            hd_debug_print("available image lib: $key");
            self::$image_libs->set($key, $value);
        }

        $action = null;
        $message = trim((string)safe_get_value($jsonArray, array('plugin_config', 'server_message'), ''));
        if ($message !== '') {
            hd_debug_print("server message: $message");
            $action = Action_Factory::show_title_dialog(TR::t('information'), $message, $post_action);
        }

        $this->epg_json_presets = new Hashed_Array();
        foreach ($jsonArray[EPG_JSON_PRESETS] as $key => $value) {
            if (isset($value[EPG_JSON_DISABLED])) continue;

            hd_debug_print("available epg preset: $key");

            if (!empty($value[EPG_JSON_PRESETS_URL])) {
                $value = self::get_preset_from_server($key, $value[EPG_JSON_PRESETS_URL]);
                if ($value === null) continue;
            }

            $value[EPG_JSON_PRESET_NAME] = $key;
            $this->add_json_preset($key, $value);
        }

        $this->epg_xmltv_presets = new Hashed_Array();
        foreach ($jsonArray[CONFIG_XMLTV_SOURCES] as $key => $value) {
            hd_debug_print("available xmltv preset: $key");
            $this->epg_xmltv_presets->set($key, $value);
        }

        if ($jsonArray === false || !isset($jsonArray['providers'])) {
            hd_debug_print('Problem to get providers configuration');
            return $action;
        }

        self::$providers = new Hashed_Array();
        foreach ($jsonArray['providers'] as $item) {
            if (!isset($item['id'], $item['enable']) || $item['enable'] === false) continue;

            // The provider relies on the api_<class>.php implementation and cannot work
            // without it. Don't show such providers in the list.
            if (!empty($item['class']) && !file_exists(get_install_path("plugin_api/api_{$item['class']}.php"))) {
                hd_debug_print("api_{$item['class']} is not available. Provider {$item['id']} is skipped");
                continue;
            }

            // The provider relies on the vod_<name>.php implementation and VOD cannot work
            // without it. Disable VOD support for such providers.
            if (!empty($item['vod']) && !file_exists(get_install_path("plugin_vod/vod_{$item['vod']}.php"))) {
                hd_debug_print("vod_{$item['vod']} is not available. VOD is disabled for provider {$item['id']}");
                unset($item['vod']);
                if (isset($item['config'][CONFIG_PLAYLISTS_VOD])) {
                    unset($item['config'][CONFIG_PLAYLISTS_VOD]);
                }
            }

            $api_class = 'api_default';
            if (!empty($item['class'])) {
                $api_class = 'api_' . $item['class'];
            }

            /** @var api_default $provider */
            $provider = new $api_class($this);
            foreach ($item as $key => $value) {
                $words = explode('_', $key);
                $setter = 'set';
                foreach ($words as $word) {
                    $setter .= ucwords($word);
                }
                if (method_exists($provider, $setter)) {
                    $provider->{$setter}($value);
                } else {
                    hd_debug_print("Unknown method $setter", true);
                }
            }

            // add hidden api commands
            $commands = $provider->getApiCommands();
            $commands[API_COMMAND_GET_PLAYLIST] = MACRO_PLAYLIST_IPTV;
            $vod_playlists = $provider->GetPlaylistsVod();
            if (!empty($vod_playlists)) {
                $commands[API_COMMAND_GET_VOD] = MACRO_PLAYLIST_VOD;
            }
            $provider->setApiCommands($commands);

            // cache provider logo
            $logo = $provider->getLogo();
            $filename = basename($logo);
            $local_file = get_install_path("logo/$filename");
            if (file_exists($local_file)) {
                $provider->setLogo("plugin_file://logo/$filename");
            } else {
                $cached_file = get_cached_image_path($filename);
                $res = Curl_Wrapper::getInstance()->download_file($logo, $cached_file);
                if ($res) {
                    $provider->setLogo($cached_file);
                } else {
                    hd_debug_print("failed to download provider logo: $logo");
                }
            }
            self::$providers->set($provider->getId(), $provider);
        }

        return $action;
    }

    /**
     * Load EPG description parser (rules and the code applying them).
     * The parser is updated on the server without a new plugin release: the newest revision
     * of the downloaded and the installed file is used. Debug build always uses the installed one.
     * The downloaded copy lives DESC_PARSER_CACHE_TTL; when it expires and the download fails
     * it is kept for DESC_PARSER_RETRY_TTL more. Without a downloaded copy the installed one is used
     * and a failed download is retried after DESC_PARSER_RETRY_TTL.
     *
     * @return void
     */
    public function init_desc_parser()
    {
        if (class_exists('Desc_Parser', false)) {
            return;
        }

        $parser_file = get_install_path('lib/desc_parser.php');
        if (!HD::get_manifest_info_value('debug')) {
            $installed_rev = self::get_desc_parser_revision(file_get_contents($parser_file));
            $cached_file = get_data_path('desc_parser.php');
            $now = time();
            // without a cached copy the time of the last failed download is kept by this marker
            $failed_marker = get_data_path('desc_parser.failed');
            $cached_exists = file_exists($cached_file);
            if ($cached_exists) {
                $ttl = self::DESC_PARSER_CACHE_TTL;
                $age = $now - filemtime($cached_file);
            } else if (file_exists($failed_marker)) {
                $ttl = self::DESC_PARSER_RETRY_TTL;
                $age = $now - filemtime($failed_marker);
            } else {
                $ttl = 0;
                $age = 0;
            }

            // mtime in the future (clock was not set when it was written) is treated as expired
            if ($age < 0 || $age >= $ttl) {
                $url = sprintf(self::DESC_PARSER_URL, self::DESC_PARSER_API);
                $content = Curl_Wrapper::getInstance()->download_content($url);
                if (self::get_desc_parser_revision($content) !== false) {
                    // written aside and renamed: a half written file must never be included
                    $tmp_file = "$cached_file.tmp";
                    if (file_put_contents($tmp_file, $content) !== false && rename($tmp_file, $cached_file)) {
                        if (file_exists($failed_marker)) {
                            unlink($failed_marker);
                        }
                    }
                } else if ($cached_exists) {
                    hd_debug_print("Description parser is not available from $url, cached copy kept for 12 hours");
                    touch($cached_file, $now - self::DESC_PARSER_CACHE_TTL + self::DESC_PARSER_RETRY_TTL);
                } else {
                    hd_debug_print("Description parser is not available from $url, next try in 12 hours");
                    touch($failed_marker, $now);
                }
            }

            $cached_rev = file_exists($cached_file) ? self::get_desc_parser_revision(file_get_contents($cached_file)) : false;
            if ($cached_rev !== false && $cached_rev > $installed_rev) {
                $parser_file = $cached_file;
            }
        }

        hd_debug_print("Load description parser: $parser_file");
        require_once $parser_file;
    }

    /**
     * Revision of the description parser source or false if the source is not usable by this plugin:
     * it is included as code, so a truncated or foreign file would break the whole plugin
     *
     * @param string|bool $content
     * @return int|bool
     */
    protected static function get_desc_parser_revision($content)
    {
        if (empty($content)
            || strpos($content, '<?php') !== 0
            || substr(rtrim($content), -strlen(self::DESC_PARSER_END)) !== self::DESC_PARSER_END
            || !preg_match('/^class Desc_Parser\b/m', $content)
            || !preg_match('/^\s*const API = (\d+);/m', $content, $m) || (int)$m[1] !== self::DESC_PARSER_API
            || !preg_match('/^\s*const REVISION = (\d+);/m', $content, $m)) {
            return false;
        }

        return (int)$m[1];
    }

    /**
     * @param bool $force
     * @return int 0 - in case of error, 1 - playlist up to date and db loaded, 2 - playlist reloaded and parsed
     */
    public function load_and_parse_m3u_iptv_playlist($force = false)
    {
        hd_debug_print(null, true);

        hd_debug_print('Force playlist reload: ' . var_export($force, true));
        $base_name = $this->get_playlist_cache_filepath(true);
        $m3u_file = $base_name . '.m3u8';
        $m3u_db_file = $base_name . '.db';
        // init_playlist_db() may call this twice: an error of the first call must not be added to the second one
        Dune_Last_Error::clear_last_error(LAST_ERROR_PLAYLIST);
        try {
            $playlist_id = $this->get_active_playlist_id();
            if (!$this->is_playlist_entry_exist($playlist_id)) {
                throw new Exception('TV playlist not defined!');
            }

            $playlist_params = $this->get_playlist_parameters($playlist_id);
            hd_debug_print('Using playlist params' . json_format_unescaped($playlist_params));

            // $id_map available for all variants.
            // In one case it set by config but in another by detecting m3u playlist
            // $id_parser it's provider specific parameter

            $type = safe_get_value($playlist_params, PARAM_TYPE);
            if ($type !== PARAM_PROVIDER) {
                $this->channel_id_map = safe_get_value($playlist_params, PARAM_ID_MAPPER, '');
                hd_debug_print("ID mapper for playlist: $this->channel_id_map", true);
            } else {
                $provider = $this->get_active_provider();
                if (is_null($provider)) {
                    hd_debug_print('Unable to init provider');
                    throw new Exception('Unable to init provider!');
                }

                $id_parser = $provider->getConfigValue(CONFIG_ID_PARSER);
                if (empty($id_parser)) {
                    $this->channel_id_map = $provider->getConfigValue(CONFIG_ID_MAP);
                } else {
                    $this->channel_id_map = ATTR_PARSED_ID;
                }

                $icon_replace_pattern = array();
                if ($provider->GetProviderParameter(PARAM_SQUARE_ICON, SwitchOnOff::on) !== SwitchOnOff::on) {
                    // special case for iEdem
                    $icon_replace_pattern = $provider->getConfigValue(CONFIG_ICON_REPLACE);
                }
                self::$iptv_m3u_parser->setupParserParameters($id_parser, $icon_replace_pattern);
                hd_debug_print('Init playlist parser done!');
            }

            if (empty($this->channel_id_map)) {
                hd_debug_print('No specific mapping set using HASH', true);
                $this->channel_id_map = ATTR_CHANNEL_HASH;
            }

            hd_debug_print("Using specific ID map: $this->channel_id_map", true);

            if (!$force) {
                $is_expired = $this->is_playlist_cache_expired(true);
                if (!$is_expired) {
                    $database_attached = $this->safe_sql_playlist(SQL_ATTACH_DATABASE, $m3u_db_file, M3uParser::IPTV_DB);
                    if ($database_attached === 2) {
                        hd_debug_print("Playlist up to date. Database '" . M3uParser::IPTV_DB . "' is attached: '$m3u_db_file'");
                        // the playlist was parsed before, possibly under a different id mapping -
                        // creating the index is a no-op when it is already there
                        M3uParser::createIptvIndexes($this->sql_playlist,
                            array(COLUMN_GROUP_ID, $this->get_id_column()));
                        return 1;
                    }

                    if ($database_attached === 0) {
                        hd_debug_print("Can't attach to database: '" . M3uParser::IPTV_DB . "' with filename: '$m3u_db_file'");
                    }
                }
            }

            hd_debug_print('Playlist cache is not valid or database not exist. Reload playlist.');
            // clear playlist
            safe_unlink($m3u_file);

            // clear playlist db
            $this->safe_sql_playlist(SQL_DETACH_DATABASE, M3uParser::IPTV_DB);
            safe_unlink($m3u_db_file);

            $perf = new Perf_Collector();
            $perf->reset('start_download_playlist');

            hd_debug_print("m3u playlist: {$playlist_params[PARAM_NAME]} ($playlist_id)");

            if ($type === PARAM_PROVIDER) {
                $provider = $this->get_active_provider();
                hd_debug_print("Load provider playlist to: $m3u_file");

                if ($provider->GetPlaylistIptvId() === DIRECT_FILE_PLAYLIST_ID) {
                    $file_path = $provider->GetPlaylistIptvUrl();
                    hd_debug_print("copy file: $file_path to $m3u_file");
                    $res = copy($file_path, $m3u_file);
                    if ($res === false) {
                        $errors = error_get_last();
                        $logfile = "Copy error: " . $errors['type'] . "\n" . $errors['message'];
                    }
                } else {
                    // "direct url" chosen but the url is not entered: the request is never sent
                    if ($provider->GetPlaylistIptvId() === DIRECT_PLAYLIST_ID && trim((string)$provider->GetPlaylistIptvUrl()) === '') {
                        throw new Exception(TR::load('err_empty_playlist_url'));
                    }

                    if (!$provider->request_provider_token()) {
                        throw new Exception('Unable to get provider info to download: ' . json_encode($playlist_params));
                    }
                    $cmd = API_COMMAND_GET_PLAYLIST;
                    $opts = $provider->getCurlOpts($cmd);
                    $exec_result = $provider->execApiCommandFile($cmd, $m3u_file, $opts);
                    $res = $provider->postExecAction($cmd, $exec_result, $m3u_file);
                    if ($res === false) {
                        $logfile = Curl_Wrapper::get_error_summary();
                    }
                }
            } else {
                $uri = safe_get_value($playlist_params, PARAM_URI);
                if (empty($uri)) {
                    throw new Exception("Empty url: $uri");
                }

                if ($type === PARAM_FILE) {
                    $file_path = self::get_playlist_file_path($playlist_params);
                    if ($file_path === false) {
                        throw new Exception(TR::load('err_mount') . " $uri");
                    }
                    hd_debug_print("m3u copy local file: $file_path to $m3u_file");
                    $res = copy($file_path, $m3u_file);
                    if ($res === false) {
                        $errors = error_get_last();
                        $logfile = "Copy error: " . $errors['type'] . "\n" .$errors['message'];
                    }
                } else if ($type === PARAM_LINK || $type === PARAM_CONF) {
                    hd_debug_print("m3u download link: $uri");
                    if (!is_proto_http($uri)) {
                        throw new Exception("Incorrect playlist url: $uri");
                    }

                    $curl_wrapper = $this->setup_curl($playlist_id);
                    $res = $curl_wrapper->download_file($uri, $m3u_file);
                    $logfile = Curl_Wrapper::get_error_summary();
                } else {
                    throw new Exception('Unknown playlist type');
                }
            }

            if (!$res || !file_exists($m3u_file)) {
                $exception_msg = TR::load('err_load_playlist');
                if (!empty($logfile)) {
                    $exception_msg .= "\n\n$logfile";
                }
                throw new Exception($exception_msg);
            }

            $contents = file_get_contents($m3u_file, false, null, 0, 1024);
            if (!M3uParser::is_valid_m3u($contents)) {
                $exception_msg = TR::load('err_bad_m3u_file') . "\n\n$contents";
                throw new Exception($exception_msg);
            }

            $perf->setLabel('end_download_playlist');

            $perf->setLabel('start_parse_playlist');
            $mtime = filemtime($m3u_file);
            $date_fmt = format_datetime('Y-m-d H:i', $mtime);
            hd_debug_print("Parse playlist $m3u_file (timestamp: $mtime, $date_fmt)");

            self::$iptv_m3u_parser->setPlaylistFile($m3u_file);
            self::$iptv_m3u_parser->parseHeader();

            // update playlists xmltv sources
            $saved_source = $this->get_xmltv_sources(XMLTV_SOURCE_PLAYLIST);
            $hashes = array();
            foreach ($saved_source as $source) {
                $hashes[$source[PARAM_HASH]] = array(
                    PARAM_NAME => $source[PARAM_NAME],
                    PARAM_URI => $source[PARAM_URI],
                    PARAM_CACHE => $source[PARAM_CACHE]
                );
            }
            hd_debug_print('saved playlist sources: ' . json_format_unescaped($hashes), true);

            $sources = self::$iptv_m3u_parser->getXmltvSources();
            foreach ($sources as $url) {
                $item = array();
                $hash = Hashed_Array::hash($url);
                $item[PARAM_HASH] = $hash;
                $item[PARAM_TYPE] = PARAM_LINK;
                if (key_exists($hash, $hashes)) {
                    $item[PARAM_NAME] = $hashes[$hash][PARAM_NAME];
                    $item[PARAM_URI] = $hashes[$hash][PARAM_URI];
                    $item[PARAM_CACHE] = $hashes[$hash][PARAM_CACHE];
                } else {
                    $item[PARAM_NAME] = basename($url);
                    $item[PARAM_URI] = $url;
                    $item[PARAM_CACHE] = XMLTV_CACHE_AUTO;
                }

                hd_debug_print("playlist source: ($hash) $url", true);
                hd_debug_print(json_format_unescaped($item), true);
                $this->set_xmltv_source_parameters($item, true);
                $saved_source->erase($hash);
                $sources = $this->get_xmltv_sources(XMLTV_SOURCE_PLAYLIST);
                hd_debug_print($sources, true);
            }

            if (!empty($saved_source)) {
                foreach ($saved_source as $key => $source) {
                    hd_debug_print("Found removed playlist xmltv source: {$source[PARAM_URI]}" , true);
                    $this->remove_xmltv_source($key, true);
                }
            }

            $database_attached = $this->safe_sql_playlist(SQL_ATTACH_DATABASE, $m3u_db_file, M3uParser::IPTV_DB);
            if ($database_attached === 0) {
                $exception_msg = "Can't attach to database: $m3u_db_file with name: " . M3uParser::IPTV_DB;
                throw new Exception($exception_msg);
            }

            hd_debug_print("Database attached: $database_attached");
            $count = self::$iptv_m3u_parser->parseIptvPlaylist($this->sql_playlist,
                array(COLUMN_GROUP_ID, $this->get_id_column()));
            if (!$count) {
                $exception_msg = TR::load('err_load_playlist') . " Empty playlist!\n\n$contents";
                throw new Exception($exception_msg);
            }
            $info = "Total entries: $count";

            $perf->setLabel('end_parse_playlist');

            $report_download = $perf->getReportItem(Perf_Collector::TIME, 'start_download_playlist', 'end_download_playlist');
            $report_parse = $perf->getReportItem(Perf_Collector::TIME, 'start_parse_playlist', 'end_parse_playlist');
            $mem_report = $perf->getReportItem(Perf_Collector::MEMORY_USAGE_KB, 'start_download_playlist', 'end_parse_playlist');
            hd_print_separator();
            hd_debug_print('Parse playlist done!');
            hd_debug_print($info);
            hd_debug_print("Download time: $report_download sec");
            hd_debug_print("Parse time:    $report_parse sec");
            hd_debug_print("Memory usage:  $mem_report kb");
            hd_print_separator();
            $ret = 2;
        } catch (Exception $ex) {
            $ret = 0;

            hd_debug_print($ex->getMessage());
            $err = $ex->getMessage();
            $rq_err = Dune_Last_Error::get_last_error(LAST_ERROR_REQUEST);
            if (!empty($rq_err)) {
                $err .= "\n\n" . $rq_err;
            }

            $pl_err = Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST);
            if (!empty($pl_err)) {
                $err .= "\n\n" . $pl_err;
            }

            Dune_Last_Error::set_last_error(LAST_ERROR_PLAYLIST, $err);
            print_backtrace_exception($ex);

            safe_unlink($m3u_file);
            $this->safe_sql_playlist(SQL_DETACH_DATABASE, M3uParser::IPTV_DB);
            hd_debug_print("Clear db: $m3u_db_file");
            safe_unlink($m3u_db_file);
            hd_print_separator();
        }

        return $ret;
    }

    /**
     * @param api_default $provider
     * @return bool
     */
    public static function is_provider_m3u_vod($provider)
    {
        return $provider->get_vod_class() === 'vod_standard';
    }

    ////////////////////////////////////////////////////////
    /// init database

    /**
     * @param bool $force_reload_playlist
     * @return int 0 - in case of error, 1 - database inited playlist reloaded and parsed, 2 - playlist up to date db loaded
     */
    protected function init_playlist_db($force_reload_playlist = false)
    {
        hd_debug_print(null, true);

        Dune_Last_Error::clear_last_error(LAST_ERROR_PLAYLIST);
        Dune_Last_Error::clear_last_error(LAST_ERROR_REQUEST);

        $playlist_id = $this->get_active_playlist_id();
        if (!$this->is_playlist_entry_exist($playlist_id)) {
            $err = "Playlist info for ID: $playlist_id is not exist!";
            Dune_Last_Error::set_last_error(LAST_ERROR_PLAYLIST, $err);
            hd_debug_print($err);
            return 0;
        }

        if (!$this->init_tv_history_db()) {
            hd_debug_print("Can't connect to history database!");
            return 0;
        }

        $params = $this->get_playlist_parameters($playlist_id);
        hd_debug_print("Process playlist: {$params[PARAM_NAME]} ($playlist_id)");

        $plugin_orders_name = $this->make_base_name(PLUGIN_ORDERS, $playlist_id) . '.db';
        $db_file = get_data_path($plugin_orders_name);
        hd_debug_print("Playlist DB: $plugin_orders_name");

        // set when the check below has already downloaded and parsed a changed playlist
        $playlist_reloaded = false;
        if ($this->sql_playlist && $db_file === $this->sql_playlist->get_db_path()) {
            // attach to playlist db. if db not exist it will be created
            if (!$force_reload_playlist) {
                $parse_state = $this->load_and_parse_m3u_iptv_playlist();
                if ($parse_state === 1) {
                    hd_debug_print("Database '$plugin_orders_name' up to date!", true);
                    hd_print_separator();
                    return 2;
                }
                // the second load below only reattaches the fresh cache and reports it as up to date,
                // the channels still have to be rebuilt from the new playlist
                $playlist_reloaded = $parse_state === 2;
            }

            hd_debug_print("Resetting playlist db", true);
            $this->reset_playlist_db();
        }

        $this->reset_channels();
        $this->sql_playlist = new Sql_Wrapper($db_file);
        if (!$this->sql_playlist->is_valid()) {
            $err = "Database $db_file is not valid!";
            Dune_Last_Error::set_last_error(LAST_ERROR_PLAYLIST, $err);
            hd_debug_print($err);
            return 0;
        }

        // create group table
        $groups_info_table = self::get_table_name(GROUPS_INFO);
        $query = sprintf(self::CREATE_GROUPS_INFO_TABLE, $groups_info_table);
        $this->safe_sql_playlist(SQL_EXEC, $query);
        if ($this->safe_sql_playlist(SQL_IS_COLUMN_EXISTS, GROUPS_INFO, 'id')) {
            $tmp_table = $groups_info_table . '_tmp';
            $query = sprintf(self::CREATE_GROUPS_INFO_TABLE, $tmp_table);
            $query .= sprintf('INSERT INTO %s (%s, %s, %s, %s, %s, %s) SELECT %s, %s, %s, %s, %s, %s FROM %s;',
                $tmp_table, COLUMN_GROUP_ID, COLUMN_TITLE, COLUMN_ICON, COLUMN_ADULT, COLUMN_DISABLED, COLUMN_SPECIAL,
                COLUMN_GROUP_ID, COLUMN_TITLE, COLUMN_ICON, COLUMN_ADULT, COLUMN_DISABLED, COLUMN_SPECIAL, $groups_info_table
            );
            $query .= sprintf(Sql_Wrapper::DROP_TABLE, $groups_info_table);
            $query .= sprintf(Sql_Wrapper::ALTER_TABLE_RENAME, $tmp_table, self::get_table_name(GROUPS_INFO));
            $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
        }

        // create table
        $query = sprintf(self::CREATE_CHANNELS_INFO_TABLE, self::get_table_name(CHANNELS_INFO));
        $this->safe_sql_playlist(SQL_EXEC, $query);
        if (!$this->safe_sql_playlist(SQL_IS_COLUMN_EXISTS, CHANNELS_INFO, COLUMN_EPG_SHIFT)) {
            $query = sprintf(Sql_Wrapper::ALTER_TABLE_ADD_INT_COLUMN, self::get_table_name(CHANNELS_INFO), COLUMN_EPG_SHIFT);
            $this->safe_sql_playlist(SQL_EXEC, $query);
        }

        if (!$this->safe_sql_playlist(SQL_IS_COLUMN_EXISTS, CHANNELS_INFO, COLUMN_SHOW_TITLE)) {
            $query = sprintf("ALTER TABLE %s ADD COLUMN %s TEXT DEFAULT '';", self::get_table_name(CHANNELS_INFO), COLUMN_SHOW_TITLE);
            $this->safe_sql_playlist(SQL_EXEC, $query);
        }

        $query = sprintf("UPDATE %s SET %s=%s WHERE %s IS NULL OR TRIM(%s) = '';", self::get_table_name(CHANNELS_INFO),
            COLUMN_SHOW_TITLE, COLUMN_TITLE, COLUMN_SHOW_TITLE, COLUMN_SHOW_TITLE);
        $this->safe_sql_playlist(SQL_EXEC, $query);

        // group_id/disabled/special back get_groups()/get_channels_by_group(); changed backs
        // get_changed_channels_ids()/get_changed_channels_count() which are polled by the UI on every
        // groups/channels screen render - without these, both are full table scans
        $channels_info_table = self::get_table_name(CHANNELS_INFO);
        // one exec() per index: SQLite3::exec() stops at the first error in a glued
        // multi-statement string, which would silently skip every index after it
        $this->safe_sql_playlist(SQL_EXEC,
            sprintf('CREATE INDEX IF NOT EXISTS idx_%s_group_id ON %s (%s);', $channels_info_table, $channels_info_table, COLUMN_GROUP_ID));
        $this->safe_sql_playlist(SQL_EXEC,
            sprintf('CREATE INDEX IF NOT EXISTS idx_%s_changed ON %s (%s);', $channels_info_table, $channels_info_table, COLUMN_CHANGED));
        $this->safe_sql_playlist(SQL_EXEC,
            sprintf('CREATE INDEX IF NOT EXISTS idx_%s_disabled ON %s (%s);', $channels_info_table, $channels_info_table, COLUMN_DISABLED));
        $this->safe_sql_playlist(SQL_EXEC,
            sprintf('CREATE INDEX IF NOT EXISTS idx_%s_disabled ON %s (%s);', $groups_info_table, $groups_info_table, COLUMN_DISABLED));
        $this->safe_sql_playlist(SQL_EXEC,
            sprintf('CREATE INDEX IF NOT EXISTS idx_%s_special ON %s (%s);', $groups_info_table, $groups_info_table, COLUMN_SPECIAL));

        // create order_groups table
        $query = sprintf(self::CREATE_ORDERED_TABLE, self::get_table_name(GROUPS_ORDER), COLUMN_GROUP_ID);
        $this->safe_sql_playlist(SQL_EXEC, $query);
        // create table for favorites
        $query = sprintf(self::CREATE_ORDERED_TABLE, self::get_table_name(TV_FAV_GROUP_ID), COLUMN_CHANNEL_ID);
        $this->safe_sql_playlist(SQL_EXEC, $query);

        // add special groups to the table if the not exists
        $special_group = array(
            array(COLUMN_GROUP_ID => TV_FAV_GROUP_ID, COLUMN_TITLE => TV_FAV_GROUP_CAPTION, COLUMN_ICON => TV_FAV_GROUP_ICON),
            array(COLUMN_GROUP_ID => TV_HISTORY_GROUP_ID, COLUMN_TITLE => TV_HISTORY_GROUP_CAPTION, COLUMN_ICON => TV_HISTORY_GROUP_ICON),
            array(COLUMN_GROUP_ID => TV_CHANGED_CHANNELS_GROUP_ID, COLUMN_TITLE => TV_CHANGED_CHANNELS_GROUP_CAPTION,
                COLUMN_ICON => TV_CHANGED_CHANNELS_GROUP_ICON),
            array(COLUMN_GROUP_ID => VOD_GROUP_ID, COLUMN_TITLE => VOD_GROUP_CAPTION, COLUMN_ICON => VOD_GROUP_ICON),
            array(COLUMN_GROUP_ID => TV_ALL_CHANNELS_GROUP_ID, COLUMN_TITLE => TV_ALL_CHANNELS_GROUP_CAPTION, COLUMN_ICON => TV_ALL_CHANNELS_GROUP_ICON),
        );

        $query = '';
        foreach ($special_group as $group) {
            $group[COLUMN_DISABLED] = 0;
            $group[COLUMN_SPECIAL] = 1;
            $col = Sql_Wrapper::sql_make_list_from_keys($group);
            $val = Sql_Wrapper::sql_make_list_from_values($group);
            $query .= sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO, $groups_info_table, $col, $val);
        }
        $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);

        //////////////////////////////////////////////////////
        /// Upgrade settings to database
        $this->upgrade_orders($playlist_id);

        $state = 1;
        if ($this->is_vod_playlist($playlist_id)) {
            hd_debug_print('VOD playlist inited', true);
        } else {
            $parse_state = $this->load_and_parse_m3u_iptv_playlist($force_reload_playlist);
            if ($parse_state === 0) {
                return 0;
            }

            if ($parse_state === 1 && !$playlist_reloaded) {
                // cached playlist is not changed, its database is attached as is
                $state = 2;
            }
        }

        hd_debug_print("Playlist db initialized. State: $state");
        hd_print_separator();

        return $state;
    }

    /**
     * @param string|null $playlist_id
     * @return bool
     */
    public function init_playlist_settings_db($playlist_id = null)
    {
        hd_debug_print(null, true);

        $playlist_id = is_null($playlist_id) ? $this->get_active_playlist_id() : $playlist_id;
        if (!$this->is_playlist_entry_exist($playlist_id)) {
            $err = "Playlist info for ID: $playlist_id is not exist!";
            Dune_Last_Error::set_last_error(LAST_ERROR_PLAYLIST, $err);
            hd_debug_print($err);
            return false;
        }

        $params = $this->get_playlist_parameters($playlist_id);
        $name = safe_get_value($params, PARAM_NAME);
        hd_debug_print("Process playlist: $name ($playlist_id)");

        if ($this->sql_playlist_settings && get_data_path("$playlist_id.db") === $this->sql_playlist_settings->get_db_path()) {
            hd_debug_print("Playlist settings db already inited!", true);
        } else {
            $this->sql_playlist_settings = $this->create_playlist_settings_db($playlist_id);
            if (is_null($this->sql_playlist_settings) || !$this->sql_playlist_settings->is_valid()) {
                $err = "Database for playlist $playlist_id is not valid!";
                hd_debug_print($err);
                return false;
            }
        }

        $provider_class = safe_get_value($params, PARAM_PROVIDER);
        $provider_epg_presets = array();
        if (!empty($provider_class)) {
            $provider = $this->get_provider($playlist_id);
            if ($provider !== null) {
                // get provider config epg presets
                $provider_epg_presets = $provider->get_provider_epg_preset_names();
                $provider->check_config_values();
            }
        }

        $this->move_playlist_xmltv_source($playlist_id);
        $this->move_selected_xmltv_source($playlist_id);
        $this->update_selected_json_source($this->epg_json_presets->get_keys(), $provider_epg_presets);

        //////////////////////////////////////////////////////
        /// Upgrade settings 5.x to database
        $this->upgrade_settings($playlist_id);
        $this->upgrade_picons_source();

        $this->init_screen_view_parameters();
        $this->init_user_agent();

        hd_debug_print('Database initialized.');
        hd_print_separator();

        return true;
    }

    /**
     * @param string $playlist_id
     * @return Sql_Wrapper
     */
    public function create_playlist_settings_db($playlist_id)
    {
        $db_file = get_data_path("$playlist_id.db");
        hd_debug_print("Init playlist settings db: $playlist_id.db");
        $sql_playlist_settings = new Sql_Wrapper($db_file);
        if (!$sql_playlist_settings->is_valid()) {
            $err = "Database $db_file is not valid!";
            hd_debug_print($err);
            return $sql_playlist_settings;
        }

        // create settings table
        $query = sprintf(self::CREATE_PLAYLIST_SETTINGS_TABLE, self::SETTINGS_TABLE);
        $sql_playlist_settings->exec($query);

        // create cookies table
        $query = sprintf(self::CREATE_COOKIES_TABLE, self::COOKIES_TABLE);
        $sql_playlist_settings->exec($query);

        // create common TV Favorites table
        $query = sprintf(self::CREATE_ORDERED_TABLE, self::get_table_name(TV_FAV_COMMON_GROUP_ID), COLUMN_CHANNEL_ID);
        $sql_playlist_settings->exec($query);

        // create playlist XMLTV table
        $query = sprintf(self::CREATE_PLAYLIST_XMLTV_TABLE, self::PLAYLIST_XMLTV_TABLE);
        $sql_playlist_settings->exec($query);

        // create selected XMLTV table
        $query = sprintf(self::CREATE_SELECTED_XMTLV_TABLE, self::SELECTED_XMLTV_TABLE);
        $sql_playlist_settings->exec($query);

        // create tables for vod search, vod filters, vod favorites
        hd_debug_print('Preparing tables for VOD', true);
        $tables = array(
            VOD_FILTER_LIST => COLUMN_ITEM,
            VOD_SEARCH_LIST => COLUMN_ITEM,
            VOD_FAV_GROUP_ID => COLUMN_CHANNEL_ID,
            VOD_LIST_GROUP_ID => COLUMN_CHANNEL_ID,
        );

        foreach ($tables as $list => $column) {
            $table_name = self::get_table_name($list);
            $query = sprintf(self::CREATE_ORDERED_TABLE, $table_name, $column);
            $sql_playlist_settings->exec($query);
        }

        return $sql_playlist_settings;
    }

    ///////////////////////////////////////////////////////////////////////
    /// IPTV

    /**
     * Return false if load channels failed
     * Return true if channels loaded successful
     *
     * @param object $plugin_cookies
     * @param bool $reload_playlist
     * @return bool
     */
    public function load_channels(&$plugin_cookies, $reload_playlist = false)
    {
        hd_debug_print(null, true);
        hd_debug_print('Force playlist reload: ' . var_export($reload_playlist, true));
        hd_debug_print('Channels loaded:       ' . var_export($this->channels_loaded, true));
        hd_debug_print('Settings DB initied:   ' . var_export(!is_null($this->sql_playlist_settings), true));
        hd_debug_print('Playlist DB initied:   ' . var_export(!is_null($this->sql_playlist), true));

        if ($this->channels_loaded && !$reload_playlist && $this->sql_playlist_settings && $this->sql_playlist) {
            return true;
        }

        $this->channels_load_failed = false;
        $this->init_plugin();

        $playlist_id = $this->get_active_playlist_id();
        if ($reload_playlist) {
            // need to fully reset plugin and clear cache
            $this->reset_channels();
            $this->clear_query_cache($playlist_id);
        }

        // Init playlist db
        if (!$this->init_playlist_settings_db()) {
            $this->channels_load_failed = true;
            return false;
        }

        $playlist_state = $this->init_playlist_db($reload_playlist);
        if ($playlist_state === 0) {
            $this->channels_load_failed = true;
            return false;
        }

        if ($playlist_state === 1) {
            // playlist updated. Need to update channels db
            $this->set_playlist_last_update($playlist_id, 0);
        }

        // VOD is not loaded here, init_vod_context() loads it when it is used
        $plugin_cookies->{PARAM_COOKIE_SHOW_VOD_LIBRARIES_ICON} =
            SwitchOnOff::to_def($this->get_bool_parameter(PARAM_SHOW_VOD_LIBRARIES_ICON, false));

        if ($this->is_vod_playlist()) {
            // vod playlist loads later
            hd_debug_print('VOD playlist inited', true);
            $this->channels_loaded = true;
            return true;
        }

        $this->update_ui_settings();
        $this->delay_load_picons = is_delay_load_supported()
            && $this->get_bool_setting(PARAM_PICONS_DELAY_LOAD, false)
            && $this->is_xmltv_picons_enabled();


        $this->cleanup_stalled_locks();

        // clear ext epg
        $ext_epg_channels = get_temp_path('channel_ids.txt');
        safe_unlink($ext_epg_channels);

        Epg_Manager_Xmltv::update_active_sources($this->get_active_sources());
        $this->cleanup_active_xmltv_source();

        $perf = new Perf_Collector();
        $perf->reset('start');

        if ($this->is_xmltv_picons_enabled()) {
            Epg_Manager_Xmltv::set_xmltv_sources($this->get_active_sources());
        }

        if ($this->is_xmltv_picons_enabled()) {
            $all_sources = $this->get_active_sources();
            if ($all_sources->is_empty()) {
                hd_debug_print('No active XMLTV sources found to collect playlist icons...');
            } else if (!$this->delay_load_picons) {
                // if delay load is not enabled need to download and index xmltv source for channels at this time
                foreach ($all_sources as $params) {
                    $flag = Epg_Manager_Xmltv::check_xmltv_source($params, INDEXING_CHANNELS);
                    if ($flag > 0) {
                        $params[PARAM_CURL_CONNECT_TIMEOUT] = $this->get_parameter(PARAM_CURL_CONNECT_TIMEOUT, 30);
                        $params[PARAM_CURL_DOWNLOAD_TIMEOUT] = $this->get_parameter(PARAM_CURL_DOWNLOAD_TIMEOUT, 120);
                        Epg_Manager_Xmltv::reindex_xmltv($params, $flag, true);
                    }
                }
            }
        }

        // add provider ignored groups to known_groups if config data is changed
        $groups_info_table = self::get_table_name(GROUPS_INFO);
        $provider = $this->get_active_provider();
        if (!is_null($provider)) {
            $ignore_groups = $provider->getConfigValue(CONFIG_IGNORE_GROUPS);
            if (!empty($ignore_groups)) {
                $query = '';
                foreach ($ignore_groups as $group_id) {
                    $query .= sprintf('INSERT OR IGNORE INTO %s (%s,%s) VALUES (%s,%d);',
                        $groups_info_table, COLUMN_GROUP_ID, COLUMN_DISABLED, Sql_Wrapper::sql_quote($group_id), TRUE);
                }
                $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
            }
        }

        $last_update = (int)$this->get_playlist_last_update($playlist_id);
        $this->channels_loaded = $last_update !== 0;

        // get name of the column for channel ID
        $id_column = $this->get_id_column();

        // Playlist is not changed (2) and channels tables were built from it: nothing to update.
        // Build stamp is stored in the playlist settings db, it is lost if settings are reset
        // and it is changed if the column used for channel ID is changed.
        $build_stamp = "$id_column|$last_update";
        if (!$reload_playlist && $this->channels_loaded && $playlist_state === 2
            && $this->get_setting(PARAM_CHANNELS_BUILD_STAMP, '') === $build_stamp) {
            hd_debug_print('Playlist is not changed, channels loaded from database');
            $this->check_and_run_bg_indexing($this->get_active_sources(), $plugin_cookies);
            return true;
        }

        hd_print_separator();
        hd_debug_print('Build categories and channels...');

        $playlist_entries = $this->get_playlist_entries_count();
        $playlist_groups = $this->get_playlist_group_count();

        $channel_info_table = self::get_table_name(CHANNELS_INFO);
        $groups_order_table = self::get_table_name(GROUPS_ORDER);
        $iptv_channels = M3uParser::CHANNELS_TABLE;

        ////////////////////////////////////////////////////////////////////////////////////
        /// update tables with removed and added groups and channels

        $query = sprintf('SELECT COUNT(%s) FROM %s;', COLUMN_CHANNEL_ID, $channel_info_table);
        $is_new = $this->safe_sql_playlist(SQL_QUERY_VALUE, $query) === 0;

        // update existing database for empty group_id (converted from known_channels.settings)
        $query = sprintf("SELECT COUNT(*) FROM %s WHERE %s='';", $channel_info_table, COLUMN_GROUP_ID);
        if ($this->safe_sql_playlist(SQL_QUERY_VALUE, $query)) {
            hd_debug_print('Update groups name for converted settings', true);
            $query = sprintf("UPDATE %s SET %s = (SELECT %s FROM %s WHERE %s=%s.%s LIMIT 1) WHERE %s=''
                                      AND EXISTS (SELECT 1 FROM %s WHERE %s=%s.%s AND %s != %s.%s);", $channel_info_table,
                COLUMN_GROUP_ID, COLUMN_GROUP_ID, $iptv_channels, COLUMN_CHANNEL_ID, $iptv_channels, $id_column, COLUMN_GROUP_ID,
                $iptv_channels, COLUMN_CHANNEL_ID, $iptv_channels, $id_column, COLUMN_GROUP_ID, $iptv_channels, COLUMN_GROUP_ID);
            $this->safe_sql_playlist(SQL_EXEC, $query);
        }

        // select new groups that not present in groups table but exist in iptv_groups
        $query_new_groups = sprintf('SELECT * FROM %s WHERE %s NOT IN (SELECT %s FROM %s);',
            M3uParser::GROUPS_TABLE, COLUMN_GROUP_ID, COLUMN_GROUP_ID, $groups_info_table);
        $new_groups = $this->safe_sql_playlist(SQL_FETCH_ARRAY, $query_new_groups);
        if (!empty($new_groups)) {
            hd_debug_print('Adding new groups: ' . json_format_unescaped(extract_column($new_groups, COLUMN_GROUP_ID)), true);
            $query = '';
            foreach ($new_groups as $group_row) {
                $group_id = $group_row[COLUMN_GROUP_ID];
                $q_group_id = Sql_Wrapper::sql_quote($group_id);
                $q_group_icon = Sql_Wrapper::sql_quote(empty($group_row[COLUMN_ICON]) ? DEFAULT_GROUP_ICON : $group_row[COLUMN_ICON]);
                $query .= sprintf('INSERT OR IGNORE INTO %s (%s,%s,%s,%s) VALUES (%s,%s,%s,%d);', $groups_info_table,
                COLUMN_GROUP_ID, COLUMN_TITLE, COLUMN_ICON, COLUMN_ADULT,
                    $q_group_id, $q_group_id, $q_group_icon, $group_row[COLUMN_ADULT]);
                $query .= sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO, $groups_order_table, COLUMN_GROUP_ID, $q_group_id);

                $group_channels_order_table = self::get_table_name($group_id);
                $query .= sprintf(self::CREATE_ORDERED_TABLE, $group_channels_order_table, COLUMN_CHANNEL_ID);
                hd_debug_print("Added new group channels order: $group_id ($group_channels_order_table)", true);
            }
            $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
        }

        // Update group icons
        $query = sprintf("SELECT %s,%s from %s WHERE %s <> '';", COLUMN_GROUP_ID, COLUMN_ICON, M3uParser::GROUPS_TABLE, COLUMN_ICON);
        $groups_rows = $this->safe_sql_playlist(SQL_FETCH_ARRAY, $query);
        if (!empty($groups_rows)) {
            hd_debug_print('Update changed group id icons', true);
            $query = '';
            foreach ($groups_rows as $row) {
                $q_group_id = Sql_Wrapper::sql_quote($row[COLUMN_GROUP_ID]);
                $q_group_icon = Sql_Wrapper::sql_quote($row[COLUMN_ICON]);
                $query .= sprintf("UPDATE %s SET %s=%s WHERE %s=%s AND %s<>%s AND (%s = '' OR %s=%s);", $groups_info_table,
                    COLUMN_ICON, $q_group_icon, COLUMN_GROUP_ID, $q_group_id, COLUMN_ICON, $q_group_icon, COLUMN_ICON, COLUMN_ICON,
                    Sql_Wrapper::sql_quote(DEFAULT_GROUP_ICON));
            }
            $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
        }

        // cleanup if group removed from playlist
        $query = sprintf('SELECT %s FROM %s WHERE %s NOT IN (SELECT %s FROM %s) AND %s=%d;',
        COLUMN_GROUP_ID, $groups_info_table, COLUMN_GROUP_ID, COLUMN_GROUP_ID, M3uParser::GROUPS_TABLE, COLUMN_SPECIAL, FALSE);
        $removed_groups = $this->safe_sql_playlist(SQL_FETCH_ARRAY, $query, COLUMN_GROUP_ID);
        if (!empty($removed_groups)) {
            $groups_order_table = self::get_table_name(GROUPS_ORDER);
            $where = Sql_Wrapper::sql_make_where_clause($removed_groups, COLUMN_GROUP_ID);
            $query = sprintf(Sql_Wrapper::DELETE_FROM_WHERE_COND, $groups_order_table, $where);
            $query .= sprintf(Sql_Wrapper::DELETE_FROM_WHERE_COND, $groups_info_table, $where);
            foreach ($removed_groups as $group_id) {
                $group_channels_order_table = self::get_table_name($group_id);
                $query .= sprintf(Sql_Wrapper::DROP_TABLE_IF_EXISTS, $group_channels_order_table);
                hd_debug_print("Removing group channels order: $group_id ($group_channels_order_table)", true);
            }
            $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
        }

        // mark as removed channels that not present iptv.iptv_channels db
        $query = sprintf("SELECT %s FROM %s WHERE %s NOT IN (SELECT %s AS %s FROM %s WHERE %s NOT NULL AND %s<>'');",
            COLUMN_CHANNEL_ID, $channel_info_table, COLUMN_CHANNEL_ID, $id_column, COLUMN_CHANNEL_ID, $iptv_channels, COLUMN_CHANNEL_ID, COLUMN_CHANNEL_ID);
        $removed_channels = $this->safe_sql_playlist(SQL_FETCH_ARRAY, $query, COLUMN_CHANNEL_ID);

        $query = sprintf('SELECT %s AS %s FROM %s WHERE %s NOT IN (SELECT %s FROM %s WHERE %s<>%d);',
            $id_column, COLUMN_CHANNEL_ID, $iptv_channels, COLUMN_CHANNEL_ID, COLUMN_CHANNEL_ID, $channel_info_table, COLUMN_CHANNEL_ID, -1);
        $new_channels = $this->safe_sql_playlist(SQL_FETCH_ARRAY, $query, COLUMN_CHANNEL_ID);

        if (!empty($removed_channels)) {
            $remove_where = Sql_Wrapper::sql_make_where_clause($removed_channels, COLUMN_CHANNEL_ID);
            $query = sprintf('UPDATE %s SET %s=%d WHERE %s;', $channel_info_table, COLUMN_CHANGED, -1, $remove_where);
            $this->safe_sql_playlist(SQL_EXEC, $query);
            hd_debug_print("Removing not exist channels: $remove_where", true);
        }

        // a channel marked as removed that is back in the playlist is an ordinary channel again: it is not
        // new (its row with the user's name, zoom and hidden state is kept) and would otherwise stay hidden
        $query = sprintf("UPDATE %s SET %s=%d WHERE %s=%d AND %s IN (SELECT %s FROM %s WHERE %s NOT NULL AND %s<>'');",
            $channel_info_table, COLUMN_CHANGED, FALSE, COLUMN_CHANGED, -1,
            COLUMN_CHANNEL_ID, $id_column, $iptv_channels, $id_column, $id_column);
        $this->safe_sql_playlist(SQL_EXEC, $query);

        if (!empty($new_channels)) {
            // add new channels
            $add_where = Sql_Wrapper::sql_make_where_clause($new_channels, COLUMN_CHANNEL_ID);
            $query = sprintf('INSERT OR REPLACE INTO %s (%s,%s,%s,%s,%s) SELECT %s AS %s,%s,%s,%s,%s FROM %s WHERE %s GROUP BY %s ORDER BY ROWID;',
                $channel_info_table, COLUMN_CHANNEL_ID, COLUMN_TITLE, COLUMN_SHOW_TITLE, COLUMN_GROUP_ID, COLUMN_ADULT,
                $id_column, COLUMN_CHANNEL_ID, COLUMN_TITLE, COLUMN_TITLE, COLUMN_GROUP_ID, COLUMN_ADULT, $iptv_channels, $add_where, COLUMN_CHANNEL_ID);
            $this->safe_sql_playlist(SQL_EXEC, $query);
            hd_debug_print('Adding new channels: ' . json_format_unescaped($new_channels), true);
        }

        // update group_id title and adult if changed for channels
        $query = sprintf('SELECT ch.%s, pl.%s, pl.%s, pl.%s FROM %s AS ch
                    INNER JOIN %s as pl ON ch.%s=pl.%s WHERE ch.%s=%d AND (ch.%s!=pl.%s OR ch.%s IS NULL OR ch.%s!=pl.%s OR ch.%s OR ch.%s!=pl.%s OR ch.%s);',
            COLUMN_CHANNEL_ID, COLUMN_TITLE, COLUMN_GROUP_ID, COLUMN_ADULT, $channel_info_table,
            $iptv_channels, COLUMN_CHANNEL_ID, $id_column, COLUMN_CHANGED, FALSE, COLUMN_TITLE, COLUMN_TITLE, COLUMN_TITLE,
            COLUMN_GROUP_ID, COLUMN_GROUP_ID, COLUMN_GROUP_ID, COLUMN_ADULT, COLUMN_ADULT, COLUMN_ADULT);
        $changed_channels = $this->safe_sql_playlist(SQL_FETCH_ARRAY, $query);

        if (!empty($changed_channels)) {
            hd_debug_print('Update changed info for channels', true);
            $query = '';
            foreach ($changed_channels as $changed_channel) {
                $query .= sprintf('UPDATE %s SET %s=%s,%s=%s,%s=%d WHERE %s=%s;', $channel_info_table,
                    COLUMN_TITLE, Sql_Wrapper::sql_quote($changed_channel[COLUMN_TITLE]),
                    COLUMN_GROUP_ID, Sql_Wrapper::sql_quote($changed_channel[COLUMN_GROUP_ID]),
                    COLUMN_ADULT, $changed_channel[COLUMN_ADULT],
                    COLUMN_CHANNEL_ID, Sql_Wrapper::sql_quote($changed_channel[COLUMN_CHANNEL_ID]));
            }
            $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
        }

        // Keep the channels of the protected groups protected: the sync above restores
        // the channel flags from the playlist data, which does not know about the protection.
        $query = sprintf('UPDATE %s SET %s=%d WHERE %s=%d AND %s IN (SELECT %s FROM %s WHERE %s=%d);',
            $channel_info_table, COLUMN_ADULT, TRUE, COLUMN_ADULT, FALSE, COLUMN_GROUP_ID,
            COLUMN_GROUP_ID, $groups_info_table, COLUMN_ADULT, TRUE);
        $this->safe_sql_playlist(SQL_EXEC, $query);

        $query = '';
        if (!empty($new_groups)) {
            hd_debug_print('Fill new group channels orders', true);
            foreach ($new_groups as $group_row) {
                $group_channels_order_table = self::get_table_name($group_row[COLUMN_GROUP_ID]);
                $q_group_id = Sql_Wrapper::sql_quote($group_row[COLUMN_GROUP_ID]);

                // Add channels to orders from iptv_channels for selected group that not disabled in known_channels
                $query .= sprintf('INSERT OR IGNORE INTO %s (%s) SELECT %s FROM %s WHERE %s=%s AND %s=%d AND %s==%d ORDER BY ROWID;',
                    $group_channels_order_table, COLUMN_CHANNEL_ID, COLUMN_CHANNEL_ID, $channel_info_table,
                    COLUMN_GROUP_ID, $q_group_id, COLUMN_CHANGED, TRUE, COLUMN_DISABLED, FALSE);
            }
            $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
        }

        $existing_group_ids = $this->get_groups(PARAM_GROUP_ORDINARY, PARAM_ENABLED, COLUMN_GROUP_ID);

        hd_debug_print('Update group channels orders', true);
        $query = '';
        $num = 0;
        foreach ($existing_group_ids as $group_id) {
            if (empty($group_id)) continue;

            $group_channels_order_table = self::get_table_name($group_id);
            $q_group_id = Sql_Wrapper::sql_quote($group_id);
            $query .= sprintf('INSERT OR IGNORE INTO %s (%s) SELECT %s FROM %s WHERE %s=%s AND %s=%d AND NOT %s=%d ORDER BY ROWID;',
                $group_channels_order_table,
                COLUMN_CHANNEL_ID, COLUMN_CHANNEL_ID, $channel_info_table, COLUMN_GROUP_ID, $q_group_id, COLUMN_DISABLED, FALSE, COLUMN_CHANGED, -1);

            $query .= sprintf('DELETE FROM %s WHERE %s IN (SELECT %s FROM %s EXCEPT SELECT %s FROM %s WHERE %s=%s AND NOT %s=%d);',
                $group_channels_order_table, COLUMN_CHANNEL_ID,
                COLUMN_CHANNEL_ID, $group_channels_order_table, COLUMN_CHANNEL_ID, $channel_info_table, COLUMN_GROUP_ID, $q_group_id, COLUMN_CHANGED, -1);
            if (++$num % 100 === 0) {
                hd_debug_print("Updated $num groups", true);
                $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);
                $query = '';
            }
        }
        $this->safe_sql_playlist(SQL_EXEC_TRANSACTION, $query);

        hd_debug_print('Reset changed flag for channels in disabled groups', true);
        // the removed channels (changed = -1) of such groups stay removed
        $query = sprintf("UPDATE %s SET %s=%d, %s=%d WHERE %s<>%d AND %s IN (SELECT %s FROM %s WHERE %s=%d AND %s=%d);",
            $channel_info_table, COLUMN_CHANGED, FALSE, COLUMN_DISABLED, -1, COLUMN_CHANGED, -1, COLUMN_GROUP_ID,
            COLUMN_GROUP_ID, $groups_info_table, COLUMN_DISABLED, TRUE, COLUMN_SPECIAL, FALSE);
        $this->safe_sql_playlist(SQL_EXEC, $query);

        if ($is_new) {
            hd_debug_print('Clear changed flag for new playlist', true);
            $this->clear_changed_channels();
        }

        $known_cnt = $this->get_channels_count(TV_ALL_CHANNELS_GROUP_ID, PARAM_ALL, PARAM_ALL);
        $visible_groups_cnt = $this->get_groups_count(PARAM_GROUP_ORDINARY, PARAM_ENABLED);
        $hidden_groups_cnt = $this->get_groups_count(PARAM_GROUP_ORDINARY, PARAM_DISABLED);

        $visible_channels_cnt = $this->get_channels_count(TV_ALL_CHANNELS_GROUP_ID, PARAM_ENABLED);
        $hidden_channels_cnt = $this->get_channels_count(TV_ALL_CHANNELS_GROUP_ID, PARAM_DISABLED);
        $all_hidden_channels_cnt = $this->get_channels_count(TV_ALL_CHANNELS_GROUP_ID, PARAM_DISABLED, PARAM_ALL);

        $added_channels_cnt = $this->get_changed_channels_count(PARAM_NEW);
        $removed_channels_cnt = $this->get_changed_channels_count(PARAM_REMOVED);

        if (!$this->get_bool_setting(PARAM_SHOW_CHANGED_CHANNELS)) {
            $this->clear_changed_channels();
        }

        $perf->setLabel('end');
        $report = $perf->getFullReport();

        hd_debug_print('Is new playlist:     ' . var_export($is_new, true));
        hd_debug_print("ID column:           $id_column");
        hd_debug_print("Playlist channels:   $playlist_entries");
        hd_debug_print("Playlist groups:     $playlist_groups");
        hd_debug_print("Known channels:      $known_cnt");
        hd_debug_print("Visible channels:    $visible_channels_cnt");
        hd_debug_print("Hidden channels:     $hidden_channels_cnt");
        hd_debug_print("All hidden channels: $all_hidden_channels_cnt");
        hd_debug_print("New channels:        $added_channels_cnt");
        hd_debug_print("Removed channels:    $removed_channels_cnt");
        hd_debug_print("Visible groups:      $visible_groups_cnt");
        hd_debug_print("Hidden groups:       $hidden_groups_cnt");
        hd_debug_print('New groups:          ' . count($new_groups));
        hd_debug_print('Removed groups:      ' . count($removed_groups));
        hd_debug_print("Load time:           {$report[Perf_Collector::TIME]} secs");
        hd_debug_print("Memory usage:        {$report[Perf_Collector::MEMORY_USAGE_KB]} kb");
        hd_print_separator();

        $this->channels_loaded = true;
        $last_update = time();
        $this->set_playlist_last_update($playlist_id, $last_update);
        $this->set_setting(PARAM_CHANNELS_BUILD_STAMP, "$id_column|$last_update");

        $this->check_and_run_bg_indexing($this->get_active_sources(), $plugin_cookies);

        return true;
    }

    /**
     * @return void
     */
    public function reset_channels()
    {
        $this->reset_vod_contexts();
        $this->reset_channels_loaded();
        $this->reset_playlist_db();
    }

    /**
     * @return void
     */
    public function init_user_agent()
    {
        $user_agent = $this->get_playlist_parameter($this->get_active_playlist_id(), PARAM_USER_AGENT);
        if (empty($user_agent)) {
            hd_debug_print("Clear custom user agent");
            HD::set_dune_user_agent('');
        } else if ($user_agent !== HD::get_default_user_agent()) {
            hd_debug_print("Set custom user agent: $user_agent");
            HD::set_dune_user_agent($user_agent);
        }
    }

    /**
     * @param string|null $playlist_id
     * @return Curl_Wrapper
     */
    public function setup_curl($playlist_id = null)
    {
        if (is_null($playlist_id)) {
            $playlist_id = $this->get_active_playlist_id();
        }
        $curl_wrapper = Curl_Wrapper::getInstance($playlist_id);
        $curl_wrapper->set_playlist_id($playlist_id);
        $this->reset_curl($curl_wrapper);
        return $curl_wrapper;
    }

    /**
     * Removes the cached responses of the playlist requests, the provider or the media library
     * is asked again on the next request
     *
     * @param string|null $playlist_id null - the active playlist
     * @return void
     */
    public function clear_query_cache($playlist_id = null)
    {
        if (is_null($playlist_id)) {
            $playlist_id = $this->get_active_playlist_id();
        }

        if (empty($playlist_id)) {
            hd_debug_print("Can't clear query cache: the playlist is not set");
            return;
        }

        hd_debug_print("Clear query cache of playlist: $playlist_id", true);
        Curl_Wrapper::getInstance($playlist_id)->clear_cache();
    }

    /**
     * @param Curl_Wrapper $curl_wrapper
     */
    public function reset_curl($curl_wrapper)
    {
        hd_debug_print(null, true);

        $curl_wrapper->reset();

        $curl_wrapper->set_connect_timeout($this->get_parameter(PARAM_CURL_CONNECT_TIMEOUT, 30));
        $curl_wrapper->set_download_timeout($this->get_parameter(PARAM_CURL_DOWNLOAD_TIMEOUT, 120));
        $curl_wrapper->set_file_cache_time($this->get_parameter(PARAM_CURL_FILE_CACHE_TIME, 4));

        // the requests of a playlist use its user agent, also when it is not the active one (its VOD)
        $playlist_id = $curl_wrapper->get_playlist_id();
        if (!is_null($playlist_id)) {
            $curl_wrapper->set_user_agent($this->get_playlist_user_agent($playlist_id));
        }
    }

    /**
     * User agent of the playlist: the custom one from the playlist playback settings or the plugin default
     *
     * @param string $playlist_id
     * @return string
     */
    public function get_playlist_user_agent($playlist_id)
    {
        $user_agent = trim((string)$this->get_playlist_parameter($playlist_id, PARAM_USER_AGENT));
        return empty($user_agent) ? HD::get_default_user_agent() : $user_agent;
    }

    /**
     * @param Hashed_Array<string, array> $sources
     * @param object $plugin_cookies
     * @return void
     */
    public function check_and_run_bg_indexing($sources, $plugin_cookies)
    {
        hd_debug_print(null, true);

        $indexing_flag = 0;
        if ($this->delay_load_picons) {
            $indexing_flag |= INDEXING_CHANNELS;
        }

        $engine = $this->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        if ($engine === ENGINE_XMLTV || $engine === ENGINE_COMBINED) {
            $indexing_flag |= INDEXING_ENTRIES;
        }

        $indexing_run = false;
        foreach ($sources as $source_id => $params) {
            $indexing_run |= $this->run_bg_epg_indexing($source_id, $indexing_flag);
        }

        if ($indexing_run) {
            $plugin_cookies->ticker = 1;
        } else {
            unset($plugin_cookies->ticker);
        }
    }

    /**
     * @param string $source_id
     * @param int $indexing_flag
     * @param bool $allow_index
     * @return bool
     */
    public function run_bg_epg_indexing($source_id, $indexing_flag, $allow_index = false)
    {
        hd_debug_print(null, true);

        $allow_index |= (is_delay_load_supported() && $this->get_bool_setting(PARAM_PICONS_DELAY_LOAD, false));
        $engine = $this->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        $allow_index |= ($engine === ENGINE_XMLTV || $engine === ENGINE_COMBINED);
        if (!$allow_index) {
            return false;
        }

        $params = $this->get_xmltv_sources(XMLTV_SOURCE_ALL)->get($source_id);
        if ($params === null) {
            hd_debug_print("XMLTV source '$source_id' not found");
            return false;
        }

        if (!isset($params[PARAM_HASH])) {
            $params[PARAM_HASH] = Hashed_Array::hash($params[PARAM_URI]);
        }

        // If index is locked do not run indexing!
        if (Epg_Manager_Xmltv::is_index_locked($params[PARAM_HASH], INDEXING_ALL)) {
            hd_debug_print("Source: '$source_id': {$params[PARAM_URI]} is indexing now");
            return false;
        }

        // background indexing performed only for one url!
        hd_debug_print("Run background indexing for: '$source_id' with flag $indexing_flag: {$params[PARAM_URI]}");
        $params[PARAM_CURL_CONNECT_TIMEOUT] = $this->get_parameter(PARAM_CURL_CONNECT_TIMEOUT, 30);
        $params[PARAM_CURL_DOWNLOAD_TIMEOUT] = $this->get_parameter(PARAM_CURL_DOWNLOAD_TIMEOUT, 120);
        $config = array(
            PARAM_COOKIE_ENABLE_DEBUG => SwitchOnOff::to_def(LogSeverity::$is_debug),
            PARAM_CACHE_DIR => $this->get_parameter(PARAM_EPG_CACHE_PATH),
            PARAM_INDEXING_FLAG => $indexing_flag,
            PARAM_XMLTV => $params,
        );

        $config_file = get_temp_path(sprintf(self::PARSE_CONFIG, $source_id));
        hd_debug_print('Config: ' . json_format_unescaped($config), true);
        file_put_contents($config_file, json_format_readable($config));

        export_DuneSystem();

        $ext_php = get_platform_php();
        $script_path = get_install_path('bin/index_epg.php');
        $err_log_path = get_temp_path("{$source_id}_bg_error.log");
        $cmd = "$ext_php -f \"$script_path\" \"$config_file\" >$err_log_path 2>&1 &";
        hd_debug_print("exec: $cmd", true);
        shell_exec($cmd);
        return true;
    }

    /**
     * @param int $internet_status
     * @return void
     */
    public function set_internet_status($internet_status)
    {
        $this->internet_status = $internet_status;
    }

    /**
     * @param int $opexec_id
     * @return void
     */
    public function set_opexec_id($opexec_id)
    {
        $this->opexec_id = $opexec_id;
    }

    /**
     * @param string $preset_id
     * @return array|false
     */
    public function get_config_preset($preset_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("Preset id: '$preset_id'");
        if (empty($preset_id)) {
            return false;
        }

        if ($this->epg_json_presets->is_empty()) {
            hd_debug_print('No configured EPG presets for plugin', true);
            return false;
        }

        if (!$this->epg_json_presets->has($preset_id)) {
            hd_debug_print("$preset_id not exist in plugin configuration");
            return false;
        }

        return $this->epg_json_presets->get($preset_id);
    }

    /**
     * @return Hashed_Array
     */
    public function get_config_presets()
    {
        return $this->epg_json_presets;
    }

    /**
     * @return Hashed_Array
     */
    public function get_epg_xmltv_presets()
    {
        return $this->epg_xmltv_presets;
    }

    /**
     * Add json preset to the list of available presets.
     * Preset with aliases is added once per alias as '$key (alias)'
     *
     * @param string $key
     * @param array $value preset, EPG_JSON_PRESET_NAME must be set
     * @return void
     */
    protected function add_json_preset($key, $value)
    {
        if (isset($value[EPG_JSON_PRESET_ALIASES])) {
            $aliases = $value[EPG_JSON_PRESET_ALIASES];
            unset($value[EPG_JSON_PRESET_ALIASES]);
            foreach ($aliases as $alias) {
                $new_key = "$key ($alias)";
                $value[EPG_JSON_PRESET_ID] = $alias;
                hd_debug_print("make preset alias '$new_key': " . json_format_unescaped($value), true);
                $this->epg_json_presets->set($new_key, $value);
            }
        } else {
            hd_debug_print("make preset '$key': " . json_format_unescaped($value), true);
            $value[EPG_JSON_PRESET_ID] = $value[EPG_JSON_PRESET_NAME];
            $this->epg_json_presets->set($key, $value);
        }
    }

    /**
     * Download presets file generated by proiptv-epg-converter (epg_presets.json).
     * No copy is kept: presets are useless when the server is not reachable.
     * Placeholder of the server address in json_source is replaced by the address the file is loaded from.
     *
     * @param string $url
     * @return array presets from file, indexed by preset name. Empty if file can't be loaded.
     */
    protected static function load_server_presets($url)
    {
        hd_debug_print(null, true);

        $curl_wrapper = Curl_Wrapper::getInstance();
        $curl_wrapper->set_connect_timeout(10);
        $curl_wrapper->set_download_timeout(20);
        $json = $curl_wrapper->download_content($url, Curl_Wrapper::RET_ARRAY);
        if (empty($json[EPG_JSON_PRESETS]) || !is_array($json[EPG_JSON_PRESETS])) {
            hd_debug_print("Unable to load EPG presets from: $url");
            return array();
        }

        $base_url = substr($url, 0, strrpos($url, '/'));
        $presets = array();
        foreach ($json[EPG_JSON_PRESETS] as $name => $preset) {
            if (!is_array($preset) || isset($preset[EPG_JSON_DISABLED]) || empty($preset[EPG_JSON_SOURCE])) continue;

            $preset[EPG_JSON_SOURCE] = str_replace(EPG_JSON_PRESETS_PLACEHOLDER, $base_url, $preset[EPG_JSON_SOURCE]);
            $presets[$name] = $preset;
        }

        hd_debug_print("Loaded EPG presets from $url: " . implode(', ', array_keys($presets)), true);
        return $presets;
    }

    /**
     * Get preset referenced by providers config from EPG server.
     * Preset is not usable without the server, so nothing is returned if server presets can't be loaded.
     *
     * @param string $key
     * @param string $url url to presets file
     * @return array|null
     */
    protected static function get_preset_from_server($key, $url)
    {
        $presets = self::load_server_presets($url);
        if (empty($presets)) {
            hd_debug_print("EPG server $url is not available, preset '$key' skipped");
            return null;
        }

        if (isset($presets[$key])) {
            return $presets[$key];
        }

        if (count($presets) === 1) {
            return reset($presets);
        }

        hd_debug_print("No EPG preset '$key' found on server $url, preset skipped");
        return null;
    }

    /**
     * Make url to presets file from url entered by user.
     * Base url of the EPG server is completed by presets file name.
     *
     * @param string $url
     * @return string
     */
    public static function make_epg_presets_url($url)
    {
        $url = rtrim(trim($url), '/');
        if (strtolower(substr($url, -5)) !== '.json') {
            $url .= '/' . EPG_JSON_PRESETS_FILE;
        }
        return $url;
    }

    /**
     * Name of the EPG server used as prefix of the presets names: host and path without scheme
     *
     * @param string $url url to presets file
     * @return string
     */
    public static function get_epg_server_name($url)
    {
        $base_url = substr($url, 0, strrpos($url, '/'));
        return preg_replace('#^https?://#i', '', $base_url);
    }

    /**
     * User defined EPG servers (urls to presets file)
     *
     * @return array
     */
    public function get_epg_json_servers()
    {
        $servers = json_decode($this->get_parameter(PARAM_EPG_JSON_SERVERS, '[]'), true);
        return is_array($servers) ? $servers : array();
    }

    /**
     * Add user defined EPG server
     *
     * @param string $url url to presets file
     * @return bool false if server not returns any usable presets
     */
    public function add_epg_json_server($url)
    {
        if (!count(self::load_server_presets($url))) {
            return false;
        }

        $servers = $this->get_epg_json_servers();
        if (!in_array($url, $servers)) {
            $servers[] = $url;
            $this->set_parameter(PARAM_EPG_JSON_SERVERS, json_encode($servers));
        }

        $this->load_epg_json_servers();
        $this->update_all_json_source($this->epg_json_presets);
        return true;
    }

    /**
     * Remove user defined EPG server, its presets and cached epg
     *
     * @param string $url url to presets file
     * @return void
     */
    public function remove_epg_json_server($url)
    {
        $servers = array_values(array_diff($this->get_epg_json_servers(), array($url)));
        $this->set_parameter(PARAM_EPG_JSON_SERVERS, json_encode($servers));

        foreach ($this->epg_json_presets as $key => $preset) {
            if (safe_get_value($preset, EPG_JSON_SERVER) === $url) {
                Epg_Manager_Json::clear_epg_files(Hashed_Array::hash($key));
            }
        }

        $this->load_epg_json_servers();
        $this->update_all_json_source($this->epg_json_presets);
        // selection of other playlists is cleaned up when the playlist is loaded
        if ($this->sql_playlist_settings) {
            $this->update_selected_json_source($this->epg_json_presets->get_keys(), array());
        }
    }

    /**
     * (Re)load presets of the user defined EPG servers
     *
     * @return void
     */
    public function load_epg_json_servers()
    {
        hd_debug_print(null, true);

        if (is_null($this->epg_json_presets)) {
            return;
        }

        $old_keys = array();
        foreach ($this->epg_json_presets as $key => $preset) {
            if (isset($preset[EPG_JSON_SERVER])) {
                $old_keys[] = $key;
            }
        }

        if (!empty($old_keys)) {
            $this->epg_json_presets->erase_keys($old_keys);
        }

        foreach ($this->get_epg_json_servers() as $url) {
            $server_name = self::get_epg_server_name($url);
            foreach (self::load_server_presets($url) as $name => $preset) {
                hd_debug_print("available epg server preset: $server_name ($name)");
                $preset[EPG_JSON_PRESET_NAME] = $name;
                $preset[EPG_JSON_SERVER] = $url;
                $this->add_json_preset(isset($preset[EPG_JSON_PRESET_ALIASES]) ? $server_name : "$server_name ($name)", $preset);
            }
        }
    }

    /**
     * @return bool
     */
    public function is_vod_enabled()
    {
        return $this->vod_enabled;
    }

    /**
     * @return bool
     */
    public function is_ext_epg_enabled()
    {
        return is_ext_epg_supported() && $this->get_bool_setting(PARAM_SHOW_EXT_EPG);
    }

    /**
     * @param bool $is_classic
     * @return string
     */
    public function get_default_channel_icon($is_classic)
    {
        if ($is_classic) {
            if (empty($this->default_channel_icon_classic)) {
                $this->default_channel_icon_classic = DEFAULT_CHANNEL_ICON_PATH;
            }
            return $this->default_channel_icon_classic;
        }

        if (empty($this->default_channel_icon_newui)) {
            $this->default_channel_icon_newui = $this->get_bool_setting(PARAM_NEWUI_SQUARE_ICONS, false)
                ? DEFAULT_CHANNEL_ICON_PATH_SQ
                : DEFAULT_CHANNEL_ICON_PATH;
        }
        return $this->default_channel_icon_newui;
    }

    /**
     * @param string $name
     * @return api_default|null
     */
    public function create_provider_class($name)
    {
        if (empty($name)) {
            return null;
        }

        /** @var api_default $api_class */
        $api_class = self::$providers->get($name);
        return is_null($api_class) ? null : clone $api_class;
    }

    /**
     * @return bool
     */
    public function has_active_provider()
    {
        if (is_null($this->active_provider)) {
            $this->active_provider = $this->get_provider($this->get_active_playlist_id(), true);
        }

        return !is_null($this->active_provider);
    }

    /**
     * @return api_default|null
     */
    public function get_active_provider()
    {
        if (is_null($this->active_provider)) {
            $this->active_provider = $this->get_provider($this->get_active_playlist_id(), true);
        }

        return $this->active_provider;
    }

    /**
     * @param string $playlist_id
     * @param bool $request_token
     * @return api_default|null
     */
    public function get_provider($playlist_id, $request_token = false)
    {
        if ($playlist_id === $this->get_active_playlist_id() && $this->active_provider !== null) {
            return $this->get_active_provider();
        }

        $params = $this->get_playlist_parameters($playlist_id);
        if (safe_get_value($params, PARAM_TYPE) !== PARAM_PROVIDER) {
            return null;
        }

        $provider_id = safe_get_value($params, PARAM_PROVIDER);
        $provider = $this->create_provider_class($provider_id);
        if (is_null($provider)) {
            hd_debug_print("unknown provider class: $provider_id");
            return null;
        }

        if ($provider->getEnable()) {
            $provider->set_provider_playlist_id($playlist_id);
            $name = $provider->getName();
            hd_debug_print("Using provider $provider_id ($name) playlist id: $playlist_id");
            if ($request_token && !$provider->request_provider_token()) {
                hd_debug_print("Can't get provider token");
            }
        } else {
            hd_debug_print("provider $provider_id is disabled");
            $provider = null;
        }


        return $provider;
    }

    /**
     * @return string
     */
    public function get_active_playlist_id()
    {
        $id = $this->get_parameter(PARAM_CUR_PLAYLIST_ID);
        if (!$this->is_playlist_entry_exist($id) && $this->get_all_playlists_count()) {
            $ids = $this->get_all_playlists_ids();
            $id = reset($ids);
            $this->set_active_playlist_id($id);
        }

        Vod_Context::$active_playlist_id = $id;
        return $id;
    }

    /**
     * @param string $id
     * @return void
     */
    public function set_active_playlist_id($id)
    {
        hd_debug_print(null, true);

        $this->set_parameter(PARAM_CUR_PLAYLIST_ID, $id);
        Vod_Context::$active_playlist_id = $id;
        $this->active_provider = null;
        // the VOD context of the active playlist shares its settings db, init_vod_context() loads the new one
        $this->reset_vod_contexts();
        $this->reset_playlist_db();
    }

    /**
     * @param string $playlist_id
     * @param int $direction
     * @return bool
     */
    public function arrange_playlist_order_rows($playlist_id, $direction)
    {
        return $this->arrange_rows(self::PLAYLISTS_TABLE, COLUMN_PLAYLIST_ID, $playlist_id, $direction);
    }

    ///////////////////////////////////////////////////////////////////////////
    // EPG Manager

    /**
     * @return Epg_Manager_Xmltv
     */
    public function &get_xmltv_epg_manager()
    {
        return $this->xmltv_epg_manager;
    }

    /**
     * @return Epg_Manager_Json
     */
    public function &get_json_epg_manager()
    {
        return $this->json_epg_manager;
    }

    /**
     * @param string $fav_op_type
     * @param string $movie_id
     * @return void
     */
    public function change_vod_favorites($fav_op_type, $movie_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("action: $fav_op_type, moive id: $movie_id", true);
        $this->vod_local_changed = true;

        switch ($fav_op_type) {
            case PLUGIN_FAVORITES_OP_ADD:
                if ($this->change_channels_order(VOD_FAV_GROUP_ID, $movie_id, false)) {
                    hd_debug_print("Movie id: $movie_id added to favorites");
                }
                break;

            case PLUGIN_FAVORITES_OP_REMOVE:
                if ($this->change_channels_order(VOD_FAV_GROUP_ID, $movie_id, true)) {
                    hd_debug_print("Movie id: $movie_id removed from favorites");
                }
                break;

            case ACTION_ITEMS_CLEAR:
                hd_debug_print('Movie favorites cleared');
                $this->remove_channels_order(VOD_FAV_GROUP_ID);
                break;

            case PLUGIN_FAVORITES_OP_MOVE_UP:
                $this->arrange_channels_order_rows(VOD_FAV_GROUP_ID, $movie_id, Ordered_Array::UP);
                break;

            case PLUGIN_FAVORITES_OP_MOVE_DOWN:
                $this->arrange_channels_order_rows(VOD_FAV_GROUP_ID, $movie_id, Ordered_Array::DOWN);
                break;
            default:
        }
    }

    /**
     * The url substitution puts the server or stream id into the playlist url. When the parameter is not set
     * (e.g. the server was never selected) the substitution would leave an empty host or path part,
     * so the url from the playlist is used as is.
     *
     * @param api_default $provider
     * @param string $replace
     * @return bool
     */
    protected function is_url_subst_applicable($provider, $replace)
    {
        foreach (array(MACRO_SERVER_ID, MACRO_STREAM_ID) as $macro) {
            if (strpos($replace, $macro) !== false && trim($provider->GetProviderParameter($macro)) === '') {
                hd_debug_print("Url substitution skipped: $macro is not set");
                return false;
            }
        }

        return true;
    }

    /**
     * Generate url from template with macros substitution
     * Make url ts wrapped
     * @param array $channel_row
     * @param int $archive_ts
     * @param bool $clean
     * @return string
     * @throws Exception
     */
    public function generate_stream_url($channel_row, $archive_ts = -1, $clean = false)
    {
        hd_debug_print(null, true);

        hd_debug_print("Generate stream url for channel id: {$channel_row[COLUMN_CHANNEL_ID]} '{$channel_row[COLUMN_TITLE]}'");

        // replace all macros
        $stream_url = $channel_row[COLUMN_PATH];
        if (empty($stream_url)) {
            throw new Exception('Empty url!');
        }

        $force_detect = false;
        $provider = $this->get_active_provider();
        if (!is_null($provider)) {
            $idx = $provider->GetPlaylistIptvId();
            if ($idx !== DIRECT_PLAYLIST_ID && $idx !== DIRECT_FILE_PLAYLIST_ID) {
                $url_subst = $provider->getConfigValue(CONFIG_URL_SUBST);
                if (!empty($url_subst) && $this->is_url_subst_applicable($provider, $url_subst['replace'])) {
                    $stream_url = preg_replace($url_subst['regex'], $url_subst['replace'], $stream_url);
                    $stream_url = $provider->replace_macros($stream_url);
                }

                $streams = $provider->GetStreams();
                if (!empty($streams)) {
                    $idx = $provider->GetProviderParameter(MACRO_STREAM_ID);
                    $force_detect = (safe_get_value($streams, $idx) === 'MPEG-TS');
                }
            }

            $detect_stream = $provider->getConfigValue(PARAM_DUNE_FORCE_TS);
            if ($detect_stream) {
                $force_detect = $detect_stream;
            }
        }

        if ((int)$archive_ts !== -1) {
            $m3u_info = self::$iptv_m3u_parser->getM3uInfo();
            if (!empty($m3u_info)) {
                $catchup = self::$iptv_m3u_parser->getM3uInfo()->getCatchupType();
            }

            if (empty($catchup) && !is_null($provider)) {
                $catchup = $provider->getConfigValue(CONFIG_PLAYLIST_CATCHUP);
                hd_debug_print("set catchup params from config: $catchup", true);
            }

            if (empty($catchup) && strpos($stream_url, 'mpegts') !== false) {
                $catchup = ATTR_CATCHUP_FLUSSONIC;
                hd_debug_print("force catchup params for mpegts: $catchup", true);
            }

            $user_catchup = $this->get_setting(PARAM_USER_CATCHUP, ATTR_CATCHUP_UNKNOWN);
            if ($user_catchup !== ATTR_CATCHUP_UNKNOWN) {
                $catchup = $user_catchup;
                hd_debug_print("force set user catchup: $catchup");
            }

            $channel_catchup = $channel_row[COLUMN_CATCHUP];
            if (!empty($channel_catchup)) {
                // channel catchup override playlist, user and config settings
                $catchup = $channel_catchup;
            } else if (empty($catchup)) {
                $catchup = ATTR_CATCHUP_SHIFT;
            }

            $archive_url = $channel_row[COLUMN_CATCHUP_SOURCE];
            hd_debug_print("using catchup params: $catchup", true);
            if (empty($archive_url)) {
                /** @var array $m */
                if (KnownCatchupSourceTags::is_tag(ATTR_CATCHUP_SHIFT, $catchup)) {
                    $archive_url = $stream_url
                        . ((strpos($stream_url, '?') !== false) ? '&' : '?')
                        . 'utc=${start}&lutc=${timestamp}';
                    hd_debug_print("archive url template (shift): $archive_url", true);
                } else if (KnownCatchupSourceTags::is_tag(ATTR_TIMESHIFT, $catchup)) {
                    $archive_url = $stream_url
                        . ((strpos($stream_url, '?') !== false) ? '&' : '?')
                        . 'timeshift=${start}&timenow=${timestamp}';
                    hd_debug_print("archive url template (timeshift): $archive_url", true);
                } else if (KnownCatchupSourceTags::is_tag(ATTR_CATCHUP_ARCHIVE, $catchup)) {
                    $archive_url = $stream_url
                        . ((strpos($stream_url, '?') !== false) ? '&' : '?')
                        . 'archive=${start}&archive_end=${end}';
                    hd_debug_print("archive url template (archive): $archive_url", true);
                } else if (KnownCatchupSourceTags::is_tag(ATTR_CATCHUP_FLUSSONIC, $catchup)
                    && preg_match("#^(https?://[^/]+)/(.+)/([^/.?]+)(\.m3u8)?(\?.+=.+)?$#", $stream_url, $m)) {
                    $params = safe_get_value($m, 5, '');
                    if ($m[3] === 'mpegts') {
                        //$archive_url = "$m[1]/$m[2]/timeshift_abs-" . '${start}' . ".ts$params";
                        $archive_url = "$m[1]/$m[2]/archive-" . catchup_params::CU_START . "-14400.ts$params";
                    } else {
                        $ext = safe_get_value($m, 4, '');
                        $archive_url = "$m[1]/$m[2]/$m[3]-" . catchup_params::CU_START . "-14400$ext$params";
                    }
                    hd_debug_print("archive url template (flussonic): $archive_url", true);
                } else if (KnownCatchupSourceTags::is_tag(ATTR_CATCHUP_XTREAM_CODES, $catchup)
                    && preg_match("#^(https?://[^/]+)/(?:live/)?([^/]+)/([^/]+)/([^/.]+)(\.m3u8?)?$#", $stream_url, $m)) {
                    $extension = ltrim(safe_get_value($m, 5, ''), '.');
                    if ($extension === '') {
                        $extension = 'ts';
                    }
                    $archive_url = "$m[1]/timeshift/$m[2]/$m[3]/240/{Y}-{m}-{d}:{H}-{M}/$m[4].$extension";
                    hd_debug_print("archive url template (xtream code): $archive_url", true);
                } else {
                    // if no info about catchup, use 'shift'
                    $archive_url = $stream_url
                        . ((strpos($stream_url, '?') !== false) ? '&' : '?')
                        . 'utc=${start}&lutc=${timestamp}';
                    hd_debug_print("archive url template (default shift): $archive_url", true);
                }
            } else if (!is_proto_http($archive_url)) {
                $archive_url = $stream_url
                    . ((strpos($stream_url, '?') !== false) ? '&' : '?')
                    . ltrim($archive_url, "?");
                hd_debug_print("archive url template (append): $archive_url", true);
            } else {
                hd_debug_print("archive url template (playlist): $archive_url", true);
            }

            $stream_url = $archive_url;

            $replaces = array();
            $now = time();
            $replaces[catchup_params::CU_START] = $archive_ts;
            $replaces[catchup_params::CU_UTC] = $archive_ts;
            $replaces[catchup_params::CU_CURRENT_UTC] = $now;
            $replaces[catchup_params::CU_TIMESTAMP] = $now;
            $replaces[catchup_params::CU_END] = $now;
            $replaces[catchup_params::CU_UTCEND] = $now;
            $replaces[catchup_params::CU_OFFSET] = $now - $archive_ts;
            $replaces[catchup_params::CU_DURATION] = 14400;
            $replaces[catchup_params::CU_DURMIN] = 240;
            $replaces[catchup_params::CU_YEAR] = $replaces[catchup_params::CU_START_YEAR] = date('Y', $archive_ts);
            $replaces[catchup_params::CU_MONTH] = $replaces[catchup_params::CU_START_MONTH] = date('m', $archive_ts);
            $replaces[catchup_params::CU_DAY] = $replaces[catchup_params::CU_START_DAY] = date('d', $archive_ts);
            $replaces[catchup_params::CU_HOUR] = $replaces[catchup_params::CU_START_HOUR] = date('H', $archive_ts);
            $replaces[catchup_params::CU_MIN] = $replaces[catchup_params::CU_START_MIN] = date('i', $archive_ts);
            $replaces[catchup_params::CU_SEC] = $replaces[catchup_params::CU_START_SEC] = date('s', $archive_ts);
            $replaces[catchup_params::CU_END_YEAR] = date('Y', $now);
            $replaces[catchup_params::CU_END_MONTH] = date('m', $now);
            $replaces[catchup_params::CU_END_DAY] = date('d', $now);
            $replaces[catchup_params::CU_END_HOUR] = date('H', $now);
            $replaces[catchup_params::CU_END_MIN] = date('i', $now);
            $replaces[catchup_params::CU_END_SEC] = date('s', $now);

            hd_debug_print('replaces: ' . json_format_unescaped($replaces), true);
            foreach ($replaces as $key => $value) {
                if (strpos($stream_url, $key) !== false) {
                    hd_debug_print("replace $key to $value", true);
                    $stream_url = str_replace($key, $value, $stream_url);
                }
            }
        }

        if (!$clean) {
            $dune_params_str = $this->generate_dune_params($channel_row[COLUMN_CHANNEL_ID],
                json_decode(safe_get_value($channel_row, COLUMN_EXT_PARAMS), true));

            if (!empty($dune_params_str)) {
                $stream_url .= DUNE_PARAMS_MAGIC . $dune_params_str;
            }

            $detect_ts = $this->get_bool_setting(PARAM_DUNE_FORCE_TS, false) || $force_detect;
            $stream_url = make_ts($stream_url, $detect_ts);
        }

        return $stream_url;
    }

    /**
     * Dune params of the playback: the playlist ones, the provider ones and the user agent of the playlist
     *
     * @param string|null $playlist_id null - the active playlist
     * @return array
     */
    public function collect_dune_params($playlist_id = null)
    {
        $active_id = $this->get_active_playlist_id();
        if (is_null($playlist_id)) {
            $playlist_id = $active_id;
        }

        $params = $this->get_playlist_parameters($playlist_id);
        if (safe_get_value($params, PARAM_USE_DUNE_PARAMS, SwitchOnOff::on) === SwitchOnOff::off) {
            return array();
        }

        $dune_params = dune_params_to_array(safe_get_value($params, PARAM_DUNE_PARAMS));

        $provider = $playlist_id === $active_id ? $this->get_active_provider() : $this->get_provider($playlist_id);
        if (!is_null($provider)) {
            // no array_unique(): it would drop every parameter whose value equals another one's (two flags ':1')
            $dune_params = safe_merge_array($dune_params, dune_params_to_array($provider->getConfigValue(PARAM_DUNE_PARAMS)));
        }

        $playlist_user_agent = $this->get_playlist_user_agent($playlist_id);
        if ($playlist_user_agent !== HD::get_default_user_agent()) {
            $user_agent = "User-Agent: " . $playlist_user_agent;
            if (!empty($user_agent)) {
                if (!isset($dune_params['http_headers'])) {
                    $dune_params['http_headers'] = $user_agent;
                } else {
                    $pos = strpos($dune_params['http_headers'], "User-Agent:");
                    if ($pos === false) {
                        $dune_params['http_headers'] .= "," . $user_agent;
                    }
                }
            }
        }

        return $dune_params;
    }

    /**
     * Sets the User-Agent header in a dune_params http_headers value. Headers are separated by a single comma,
     * a comma inside a value is doubled (',,').
     *
     * @param string $headers
     * @param string $user_agent already escaped for dune_params
     * @return string
     */
    protected static function replace_user_agent_header($headers, $user_agent)
    {
        $headers = trim(preg_replace('/(?:^|(?<!,),(?!,))User-Agent:.*?(?=(?<!,),(?!,)|$)/', '', $headers), ',');
        return ($headers === '' ? '' : "$headers,") . "User-Agent: $user_agent";
    }

    /**
     * @param string $channel_id
     * @param array $ext_params
     * @return string
     */
    public function generate_dune_params($channel_id, $ext_params)
    {
        $dune_params = $this->collect_dune_params();

        if (!empty($ext_params[PARAM_EXT_VLC_OPTS])) {
            $ext_vlc_opts = array();
            $channel_dune_params = array();
            foreach ((array)$ext_params[PARAM_EXT_VLC_OPTS] as $value) {
                $pair = explode('=', $value, 2);
                if (count($pair) < 2) continue;

                $key = strtolower(trim($pair[0]));
                $value = trim($pair[1]);
                if ($key === 'dune-params') {
                    // dune-params=key:value,key2:value2 (the same format as dune_params setting),
                    // may be repeated in several #EXTVLCOPT lines
                    $channel_dune_params = safe_merge_array($channel_dune_params, dune_params_to_array($value));
                } else {
                    $ext_vlc_opts[$key] = $value;
                }
            }

            // channel dune-params override playlist and provider values
            $dune_params = safe_merge_array($dune_params, $channel_dune_params);

            // #EXTVLCOPT http-user-agent from playlist has the highest priority
            if (isset($ext_vlc_opts['http-user-agent'])) {
                $dune_params['http_headers'] = "User-Agent: " . $ext_vlc_opts['http-user-agent'];
            }
        }

        if (!empty($ext_params[PARAM_EXT_HTTP])) {
            foreach ($ext_params[PARAM_EXT_HTTP] as $key => $value) {
                $ext_params[TAG_EXTHTTP][strtolower($key)] = $value;
            }

            if (isset($ext_params[TAG_EXTHTTP]['user-agent'])) {
                $ch_useragent = $ext_params[TAG_EXTHTTP]['user-agent'];

                // escape commas for dune_params
                if (strpos($ch_useragent, ',,') !== false) {
                    $ch_useragent = str_replace(array(',,', ',', '%2C%2C'), array('%2C%2C', ',,', ',,'), $ch_useragent);
                } else {
                    $ch_useragent = str_replace(',', ',,', $ch_useragent);
                }

                // the channel user agent replaces the playlist one and keeps the other headers;
                // not encoded here: http_build_query() below encodes the value once, as for the other headers
                $dune_params['http_headers'] = self::replace_user_agent_header(
                    safe_get_value($dune_params, 'http_headers', ''), $ch_useragent);
            }
        }

        if (!is_null($channel_id) && $this->get_bool_setting(PARAM_PER_CHANNELS_ZOOM)) {
            $zoom_data = $this->get_channel_zoom($channel_id);
            if (!empty($zoom_data)) {
                $dune_params[COLUMN_ZOOM] = $zoom_data;
            }
        }

        if (empty($dune_params)) {
            return "";
        }

        $magic = str_replace(array('=', '+'), array(':', '%20'), http_build_query($dune_params, null, ','));
        hd_debug_print("dune_params: $magic", true);

        return $magic;
    }

    /**
     * @param MediaURL $media_url
     * @param int $archive_ts
     * @return array|null
     * @throws Exception
     */
    public function tv_player_exec($media_url, $archive_ts = -1)
    {
        if (!$this->get_channel_ext_player($media_url->{PARAM_CHANNEL_ID})) {
            return Action_Factory::tv_play($media_url);
        }

        $channel_row = $this->get_channel_info($media_url->{PARAM_CHANNEL_ID});
        if (empty($channel_row)) {
            throw new Exception('Unknown channel');
        }

        start_external_player($this->generate_stream_url($channel_row, $archive_ts, true));
        return null;
    }

    /**
     * @return string
     */
    public function get_fav_id()
    {
        return $this->get_bool_setting(PARAM_USE_COMMON_FAV, false) ? TV_FAV_COMMON_GROUP_ID : TV_FAV_GROUP_ID;
    }

    /**
     * @return string
     */
    public function get_fav_caption()
    {
        return $this->get_bool_setting(PARAM_USE_COMMON_FAV, false) ? TR::t('plugin_common_favorites') : TR::t('plugin_favorites');
    }

    /**
     * @return string
     */
    public function get_history_path()
    {
        $path = smb_tree::get_folder_info($this->get_parameter(PARAM_HISTORY_PATH));
        if (empty($path)) {
            $path = get_data_path(HISTORY_SUBDIR);
        }

        $path = get_slash_trailed_path($path);

        create_path($path);

        return $path;
    }

    /**
     * History path can be local or network share
     *
     * @param string|null $path plain or smb json encoded path
     * @return void
     */
    public function set_history_path($path = null)
    {
        if (empty($path)) {
            $this->set_parameter(PARAM_HISTORY_PATH, get_data_path(HISTORY_SUBDIR));
        } else if ($path !== get_data_path(HISTORY_SUBDIR)) {
            $this->set_parameter(PARAM_HISTORY_PATH, $path);
            create_path(smb_tree::get_folder_info($path));
        }
    }

    /**
     * Set new XMLTV cache dir or init default and set Epg_Manager_Xmltv cache path
     * Cache dir can be only local, no network path
     *
     * @param string|null $new_cache_dir
     * @return string slash trailed path
     */
    public function init_epg_cache_dir($new_cache_dir = null)
    {
        $new_cache_dir = get_slash_trailed_path(str_replace('//', '/', $new_cache_dir));
        $cur_cache_dir = $this->get_parameter(PARAM_EPG_CACHE_PATH);
        if (empty($new_cache_dir)) {
            // just init current settings
            if (empty($cur_cache_dir)) {
                // set to default
                $new_cache_dir = get_slash_trailed_path(get_data_path(XMLTV_EPG_CACHE_SUBDIR));
                $this->set_parameter(PARAM_EPG_CACHE_PATH, $new_cache_dir);
            } else {
                $new_cache_dir = $cur_cache_dir;
            }
        } else if ($new_cache_dir !== $cur_cache_dir) {
            // set to new value
            Epg_Manager_Xmltv::clear_epg_files();
            $this->set_parameter(PARAM_EPG_CACHE_PATH, $new_cache_dir);
        }

        Epg_Manager_Xmltv::set_cache_dir($new_cache_dir);
        return $new_cache_dir;
    }

    /**
     * Set new JSON cache dir or init default and set Epg_Manager_Json cache path
     * Cache dir can be only local, no network path
     *
     * @param string|null $new_cache_dir
     * @return string slash trailed path
     */
    public function init_json_cache_dir($new_cache_dir = null)
    {
        $new_cache_dir = get_slash_trailed_path(str_replace('//', '/', $new_cache_dir));
        $cur_cache_dir = $this->get_parameter(PARAM_EPG_JSON_CACHE_PATH);
        if (empty($new_cache_dir)) {
            // just init current settings
            if (empty($cur_cache_dir)) {
                // set to default
                $new_cache_dir = get_slash_trailed_path(get_data_path(JSON_EPG_CACHE_SUBDIR));
                $this->set_parameter(PARAM_EPG_JSON_CACHE_PATH, $new_cache_dir);
            } else {
                $new_cache_dir = $cur_cache_dir;
            }
        } else if ($new_cache_dir !== $cur_cache_dir) {
            // set to new value
            Epg_Manager_Json::clear_epg_files();
            $this->set_parameter(PARAM_EPG_JSON_CACHE_PATH, $new_cache_dir);
        }

        Epg_Manager_Json::set_cache_dir($new_cache_dir);
        return $new_cache_dir;
    }

    /**
     * Older versions kept XMLTV and JSON cache in one folder (epg_cache by default).
     * Clear the shared cache and split it into separate XMLTV and JSON folders.
     * A custom XMLTV folder is kept, the default one is moved to xmltv_epg_cache.
     *
     * @return void
     */
    protected function upgrade_epg_cache_dirs()
    {
        $old_cache_dir = $this->get_parameter(PARAM_EPG_CACHE_PATH);
        if (empty($old_cache_dir) || $this->get_parameter(PARAM_EPG_JSON_CACHE_PATH) !== '') {
            // fresh install or already upgraded
            return;
        }

        hd_debug_print("Upgrade shared EPG cache folder: $old_cache_dir");
        Epg_Manager_Xmltv::set_cache_dir($old_cache_dir);
        Epg_Manager_Xmltv::clear_epg_files();

        if ($old_cache_dir === get_slash_trailed_path(get_data_path(EPG_CACHE_SUBDIR_OLD))) {
            delete_directory($old_cache_dir);
            $this->set_parameter(PARAM_EPG_CACHE_PATH, get_slash_trailed_path(get_data_path(XMLTV_EPG_CACHE_SUBDIR)));
        }

        $this->set_parameter(PARAM_EPG_JSON_CACHE_PATH, get_slash_trailed_path(get_data_path(JSON_EPG_CACHE_SUBDIR)));
    }

    /**
     * Returns true if plugin is in VOD mode
     *
     * @param string|null $playlist_id
     * @return bool
     */
    public function is_vod_playlist($playlist_id = null)
    {
        $vod = false;
        $playlist_id = is_null($playlist_id) ? $this->get_active_playlist_id() : $playlist_id;
        $params = $this->get_playlist_parameters($playlist_id);
        if (!empty($params)) {
            $vod = safe_get_value($params, PARAM_PLAYLIST_TYPE) === CONTROL_PLAYLIST_VOD;
        }

        if (!$vod) {
            $provider = $this->get_provider($playlist_id);
            $vod = !is_null($provider) && $provider->getVodOnly();
        }

        return $vod;
    }

    /**
     * @return string
     */
    public static function get_playlist_cache_path()
    {
        $path = get_slash_trailed_path(get_data_path('playlist_cache'));
        create_path($path);
        return $path;
    }

    /**
     * Playlist parameters of a file playlist chosen at $path. A file on a network share keeps the share
     * (PARAM_NETWORK_SHARE) and gets a stable smb:// or nfs:// uri, the share is mounted again on load.
     *
     * @param string $path
     * @return array PARAM_URI, PARAM_NETWORK_SHARE
     */
    public static function make_file_playlist_params($path)
    {
        $share = smb_tree::make_network_share($path);
        if ($share === null) {
            return array(PARAM_URI => $path, PARAM_NETWORK_SHARE => '');
        }

        $uri = smb_tree::get_network_share_uri($share);
        hd_debug_print("Network playlist file: $uri");
        return array(PARAM_URI => $uri, PARAM_NETWORK_SHARE => json_encode($share));
    }

    /**
     * Current path of a file playlist, its network share is mounted if needed.
     *
     * @param array $params playlist parameters
     * @return string|false false if the network share can not be mounted
     */
    public static function get_playlist_file_path($params)
    {
        $share = safe_get_value($params, PARAM_NETWORK_SHARE);
        if (!empty($share)) {
            $share = json_decode($share, true);
            if (is_array($share)) {
                return smb_tree::get_network_share_path($share);
            }
        }

        return safe_get_value($params, PARAM_URI);
    }

    /**
     * @param array $params playlist parameters
     * @return bool
     */
    public static function is_network_file_playlist($params)
    {
        return safe_get_value($params, PARAM_TYPE) === PARAM_FILE && safe_get_value($params, PARAM_NETWORK_SHARE, '') !== '';
    }

    /**
     * @return string
     */
    public function get_playlist_cache_filepath($is_tv)
    {
        if ($is_tv) {
            return self::get_playlist_cache_path() . $this->make_base_name(IPTV_PLAYLIST);
        }

        return $this->get_vod_cache_filepath($this->get_active_playlist_id(), $this->get_active_provider());
    }

    /**
     * Cache base name (without extension) of the VOD playlist
     *
     * @param string $playlist_id
     * @param api_default|null $provider provider of the playlist
     * @return string
     */
    public function get_vod_cache_filepath($playlist_id, $provider)
    {
        $base_name = self::get_playlist_cache_path() . $this->make_base_name(VOD_PLAYLIST, $playlist_id, false);
        // every provider vod playlist has its own cache, the default one keeps the plain name
        $vod_playlists = is_null($provider) ? null : $provider->GetPlaylistsVod();
        if (!empty($vod_playlists)) {
            $vod_idx = $provider->GetPlaylistVodId();
            if (!empty($vod_idx) && $vod_idx !== PARAM_DEFAULT_CONFIG_PLAYLIST_ID) {
                $base_name .= "_$vod_idx";
            }
        }

        return $base_name;
    }

    /**
     * Clear downloaded playlist
     * @param string|null $playlist_id
     * @return void
     */
    public function clear_playlist_cache($playlist_id)
    {
        hd_debug_print(null, true);
        if ($playlist_id === null) {
            clear_directory(self::get_playlist_cache_path());
            return;
        }

        self::$iptv_m3u_parser->clear_data();

        foreach (glob_dir(self::get_playlist_cache_path(), self::playlist_files_pattern($playlist_id)) as $file) {
            hd_debug_print("clear_playlist_cache: $file", true);
            safe_unlink($file);
        }
    }

    ///////////////////////////////////////////////////////////////////////
    // Misc.

    /**
     * @return void
     */
    public function update_ui_settings()
    {
        $this->picons_sources = $this->get_picons_sources();
        $this->default_channel_icon_classic = '';
        $this->default_channel_icon_newui = '';
    }

    /**
     * Enabled picons sources (PLAYLIST_PICONS, XMLTV_PICONS, EPG_SERVER_PICONS) in priority order
     *
     * @return array
     */
    public function get_picons_sources()
    {
        $sources = array();
        foreach (explode(',', $this->get_setting(PARAM_PICONS_SOURCE, PLAYLIST_PICONS)) as $source) {
            if (($source === PLAYLIST_PICONS || $source === XMLTV_PICONS || $source === EPG_SERVER_PICONS) && !in_array($source, $sources)) {
                $sources[] = $source;
            }
        }

        return empty($sources) ? array(PLAYLIST_PICONS) : $sources;
    }

    /**
     * @param array $sources enabled picons sources in priority order
     * @return void
     */
    public function set_picons_sources($sources)
    {
        $this->set_setting(PARAM_PICONS_SOURCE, implode(',', $sources));
        $this->update_ui_settings();
    }

    /**
     * @return bool
     */
    public function is_xmltv_picons_enabled()
    {
        return in_array(XMLTV_PICONS, $this->picons_sources);
    }

    /**
     * @param string $id
     * @return string|null
     */
    public function get_icon($id)
    {
        $archive = $this->get_image_archive();

        return is_null($archive) ? null : $archive->get_archive_url($id);
    }

    /**
     * @param array $channel_row
     * @param bool $is_classic
     * @return string
     */
    public function get_channel_picon($channel_row, $is_classic)
    {
        // look into the sources in the order set by user, the first found picon wins
        foreach ($this->picons_sources as $source) {
            if ($source === PLAYLIST_PICONS) {
                $icon_url = isset($channel_row[COLUMN_ICON]) ? $channel_row[COLUMN_ICON] : '';
            } else if ($source === EPG_SERVER_PICONS) {
                $icon_url = $this->get_epg_server_picon($channel_row);
            } else {
                $icon_url = $this->get_xmltv_picon($channel_row);
            }

            if (!empty($icon_url)) {
                return $icon_url;
            }
        }

        return $this->get_default_channel_icon($is_classic);
    }

    /**
     * @param array $channel_row
     * @return string|null
     */
    protected function get_xmltv_picon($channel_row)
    {
        if (empty($this->xmltv_epg_manager)) {
            return null;
        }

        $picon_ids = array();
        if (!empty($channel_row[COLUMN_TITLE])) {
            $picon_ids[] = to_lower($channel_row[COLUMN_TITLE]);
        }

        if (!empty($channel_row[COLUMN_EPG_ID])) {
            $picon_ids[] = $channel_row[COLUMN_EPG_ID];
        }

        if (!empty($channel_row[COLUMN_CHANNEL_ID])) {
            $picon_ids[] = $channel_row[COLUMN_CHANNEL_ID];
        }

        if (empty($picon_ids)) {
            return null;
        }

        $placeHolders = Sql_Wrapper::sql_make_list_from_values(array_unique($picon_ids));
        foreach (Epg_Manager_Xmltv::get_sources() as $key => $params) {
            $xmltv_icon_url = Epg_Manager_Xmltv::get_picon($key, $placeHolders);
            if (!empty($xmltv_icon_url)) {
                return $xmltv_icon_url;
            }
        }

        return null;
    }

    /**
     * @param array $channel_row
     * @return string|null
     */
    protected function get_epg_server_picon($channel_row)
    {
        if (empty($this->json_epg_manager)) {
            return null;
        }

        $epg_ids = self::make_epg_ids($channel_row);
        if (empty($epg_ids)) {
            return null;
        }

        foreach ($this->get_selected_json_sources() as $id) {
            $config_preset = $this->get_config_preset($id);
            if (empty($config_preset)) {
                continue;
            }

            if (!empty($config_preset[CONFIG_EPG_ID_MAP])) {
                if ($config_preset[CONFIG_EPG_ID_MAP] === 'id') {
                    $epg_ids[COLUMN_EPG_ID] = $channel_row[COLUMN_CHANNEL_ID];
                } else if (isset($channel_row[$config_preset[CONFIG_EPG_ID_MAP]])) {
                    $epg_ids[COLUMN_EPG_ID] = $channel_row[$config_preset[CONFIG_EPG_ID_MAP]];
                }
            }

            // search the picon the same way as the EPG for the channel, but a picon
            // may exist even when the source serves no EPG program for the channel
            $icon_url = Epg_Manager_Json::get_channel_picon($epg_ids, $config_preset);
            if (!empty($icon_url)) {
                return $icon_url;
            }
        }

        return null;
    }

    /**
     * @return Default_Archive
     */
    public function get_image_archive()
    {
        return Default_Archive::get_image_archive(self::ARCHIVE_ID, self::ARCHIVE_URL_PREFIX);
    }

    /**
     * Generate base name like 'edem_a1bde_orders_custom' or edem_a1bde_tv_history
     * where edem_a1bde - is playlist id, orders/tv_history - storage name,
     * custom - provider playlist id. for default provider playlist id value is omitted
     *
     * @param string $storage_name
     * @param string|null $playlist_id
     * @param bool $use_provider_playlist
     * @return string
     */
    public function make_base_name($storage_name, $playlist_id = null, $use_provider_playlist = true)
    {
        if (!empty($storage_name)) {
            $storage_name = "_$storage_name";
        }

        if (empty($playlist_id)) {
            $playlist_id = $this->get_active_playlist_id();
        }

        $provider_playlist_id = $use_provider_playlist ? $this->get_playlist_parameter($playlist_id, PARAM_PLAYLIST_IPTV_ID) : '';
        $provider_playlist_id = empty($provider_playlist_id) || $provider_playlist_id === PARAM_DEFAULT_CONFIG_PLAYLIST_ID ? '' : "_$provider_playlist_id";

        return $playlist_id . $storage_name . $provider_playlist_id;
    }

    /**
     * @param string $id
     * @return string
     */
    public static function get_group_media_url_str($id)
    {
        switch ($id) {
            case TV_FAV_GROUP_ID:
                return Starnet_Tv_Favorites_Screen::make_group_media_url_str(TV_FAV_GROUP_ID);

            case TV_HISTORY_GROUP_ID:
                return Starnet_Tv_History_Screen::make_group_media_url_str(TV_HISTORY_GROUP_ID);

            case TV_CHANGED_CHANNELS_GROUP_ID:
                return Starnet_Tv_Changed_Channels_Screen::make_group_media_url_str(TV_CHANGED_CHANNELS_GROUP_ID);

            case VOD_GROUP_ID:
                return Starnet_Vod_Category_List_Screen::make_group_media_url_str(VOD_GROUP_ID);

            case VOD_FAV_GROUP_ID:
                return Starnet_Vod_Favorites_Screen::make_group_media_url_str(VOD_FAV_GROUP_ID);

            case VOD_HISTORY_GROUP_ID:
                return Starnet_Vod_History_Screen::make_group_media_url_str(VOD_HISTORY_GROUP_ID);

            case VOD_LIST_GROUP_ID:
                return Starnet_Vod_List_Screen::make_group_media_url_str(VOD_LIST_GROUP_ID);
        }

        return Starnet_Tv_Channel_List_Screen::make_group_media_url_str($id);
    }

    ///////////////////////////////////////////////////////////////////////
    // popup menus

    /**
     * @param User_Input_Handler $handler
     * @param array $menu_items
     * @return void
     */
    public function epg_engine_menu_items($handler, &$menu_items)
    {
        $engine = $this->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        hd_debug_print("Selected engine: $engine", true);

        $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
            ENGINE_JSON, TR::t('setup_epg_cache_json'), $engine === ENGINE_JSON ? "check.png" : null);
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
            ENGINE_XMLTV, TR::t('setup_epg_cache_xmltv'), $engine === ENGINE_XMLTV ? "check.png" : null);
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
            ENGINE_COMBINED, TR::t('setup_epg_cache_combined'), $engine === ENGINE_COMBINED ? "check.png" : null);
    }

    /**
     * @param User_Input_Handler $handler
     * @param array $menu_items
     * @return void
     */
    public function epg_select_menu_engine($handler, &$menu_items)
    {
        $engine = $this->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        hd_debug_print("Selected engine: $engine", true);
        if (!in_array($engine, array(ENGINE_XMLTV, ENGINE_JSON, ENGINE_COMBINED))) {
            $engine = ENGINE_XMLTV;
            $this->set_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        }

        $engine_names = array(
            ENGINE_XMLTV => 'setup_epg_cache_xmltv',
            ENGINE_JSON => 'setup_epg_cache_json',
            ENGINE_COMBINED => 'setup_epg_cache_combined',
        );

        $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
            ACTION_EPG_CACHE_ENGINE, TR::t('setup_epg_cache_engine__1', TR::t($engine_names[$engine])), 'engine.png');

        // sources lists are editable regardless of the selected engine
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
            ACTION_ITEMS_EDIT, TR::t('setup_edit_json_list'),
            'epg.png',
            array(CONTROL_ACTION_EDIT => Starnet_Edit_Json_List_Screen::SCREEN_EDIT_JSON_LIST));

        $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
            ACTION_ITEMS_EDIT, TR::t('setup_edit_xmltv_list'),
            'epg.png',
            array(CONTROL_ACTION_EDIT => Starnet_Edit_Xmltv_List_Screen::SCREEN_EDIT_XMLTV_LIST));

        $menu_items[] = Control_Factory::menu_separator();
    }

    /**
     * @param User_Input_Handler $handler
     * @param array $menu_items
     * @param bool $is_classic
     * @return void
     */
    public function playlist_menu_items($handler, &$menu_items, $is_classic)
    {
        $menu_items[] = $this->playlist_reload_menu_item($handler);

        if (!$is_classic || $this->get_parameter(PARAM_PLAYLIST_FIRST, SwitchOnOff::off) === SwitchOnOff::off) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
                ACTION_ITEMS_EDIT,
                TR::t('select_edit_playlists'),
                'm3u_file.png',
                array(CONTROL_ACTION_EDIT => Starnet_Edit_Playlists_Screen::SCREEN_EDIT_PLAYLIST));
        }
        $menu_items[] = Control_Factory::menu_separator();
    }

    /**
     * "Refresh IPTV playlist" with the refresh icon, as the reload of a media library: reloads the active playlist
     * (ACTION_RELOAD with PARAM_CLEAR_PLAYLIST of the handler)
     *
     * @param User_Input_Handler $handler
     * @return array
     */
    public function playlist_reload_menu_item($handler)
    {
        return User_Input_Handler_Registry::create_popup_item($handler,
            ACTION_RELOAD, TR::t('playlist_iptv_reload'), 'refresh.png',
            array(PARAM_CLEAR_PLAYLIST => true));
    }

    ///////////////////////////////////////////////////////////////////////
    // Dialogs and screens

    /**
     * @return string
     */
    public function get_plugin_title()
    {
        $playlist_parameters = $this->get_playlist_parameters($this->get_active_playlist_id());
        $title = safe_get_value($playlist_parameters, PARAM_NAME);
        if (safe_get_value($playlist_parameters, PARAM_TYPE) === PARAM_PROVIDER) {
            $provider = $this->create_provider_class(safe_get_value($playlist_parameters, PARAM_PROVIDER));
            if (!is_null($provider)) {
                if ($title !== $provider->getName()) {
                    $title .= " ({$provider->getName()})";
                }

                $playlists = $provider->GetPlaylistsIptv();
                $provider_playlist_id = safe_get_value($playlist_parameters, PARAM_PLAYLIST_IPTV_ID);
                // a provider without iptv playlists (e.g. VOD only) has no playlist id
                if (!empty($provider_playlist_id) && $provider_playlist_id !== PARAM_DEFAULT_CONFIG_PLAYLIST_ID
                    && isset($playlists[$provider_playlist_id][COLUMN_NAME])) {
                    $title .= " - {$playlists[$provider_playlist_id][COLUMN_NAME]}";
                }
            }
        }

        $app_title = HD::get_manifest_info_value('app_caption');
        if (!empty($title)) {
            $app_title .= " • $title";
        }

        return $app_title;
    }

    /**
     * @param string $source_screen_id
     * @param string $action_edit
     * @param string|null $group_id
     * @param array $ret_action
     * @return array|null
     */
    public function do_edit_list_screen($source_screen_id, $action_edit, $group_id = null,
                                        $ret_action = array(PARAM_END_ACTION => ACTION_INVALIDATE, PARAM_CANCEL_ACTION => ACTION_EMPTY))
    {
        hd_debug_print("source screen: $source_screen_id, action edit: $action_edit, group_id: $group_id, ret_action: " .
            json_format_unescaped($ret_action), true);

        $post_action = null;
        if (!is_null($group_id)) {
            $ret_action[PARAM_GROUP_ID] = $group_id;
        }

        switch ($action_edit) {
            case Starnet_Edit_Hidden_List_Screen::PARAM_HIDDEN_CHANNELS:
                $ret_action[Starnet_Edit_Hidden_List_Screen::PARAM_EDIT_LIST] = $action_edit;
                $new_media_url_str = Starnet_Edit_Hidden_List_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('tv_screen_edit_hidden_channels');
                break;

            case Starnet_Edit_Hidden_List_Screen::PARAM_HIDDEN_GROUPS:
                $ret_action[Starnet_Edit_Hidden_List_Screen::PARAM_EDIT_LIST] = $action_edit;
                $new_media_url_str = Starnet_Edit_Hidden_List_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('tv_screen_edit_hidden_groups');
                break;

            case Starnet_Edit_Group_List_Screen::PARAM_EDIT_GROUPS:
                $ret_action[Starnet_Edit_Group_List_Screen::PARAM_EDIT_LIST] = $action_edit;
                $new_media_url_str = Starnet_Edit_Group_List_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('tv_screen_edit_groups');
                break;

            case Starnet_Edit_Channel_List_Screen::PARAM_EDIT_CHANNELS:
                $ret_action[Starnet_Edit_Channel_List_Screen::PARAM_EDIT_LIST] = $action_edit;
                $new_media_url_str = Starnet_Edit_Channel_List_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('tv_screen_edit_channels');
                break;

            case Starnet_Edit_Playlists_Screen::SCREEN_EDIT_PLAYLIST:
                $ret_action[PARAM_END_ACTION] = ACTION_RELOAD;
                $ret_action[PARAM_CANCEL_ACTION] = RESET_CONTROLS_ACTION_ID;
                $new_media_url_str = Starnet_Edit_Playlists_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('entry_edit_playlists_title');
                break;

            case Starnet_Edit_Xmltv_List_Screen::SCREEN_EDIT_XMLTV_LIST:
                $ret_action[PARAM_END_ACTION] = ACTION_RELOAD;
                $ret_action[PARAM_CANCEL_ACTION] = RESET_CONTROLS_ACTION_ID;
                $new_media_url_str = Starnet_Edit_Xmltv_List_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('setup_edit_xmltv_list');
                break;

            case Starnet_Edit_Json_List_Screen::SCREEN_EDIT_JSON_LIST:
                $ret_action[PARAM_END_ACTION] = ACTION_RELOAD;
                $ret_action[PARAM_CANCEL_ACTION] = RESET_CONTROLS_ACTION_ID;
                $new_media_url_str = Starnet_Edit_Json_List_Screen::make_callback_media_url_str($source_screen_id, $ret_action);
                $title = TR::t('setup_edit_json_list');
                break;

            default:
                return null;
        }

        hd_debug_print("call url: " . $new_media_url_str);
        return Action_Factory::open_folder($new_media_url_str, $title, null, null, $post_action);
    }

    /**
     * @param User_Input_Handler $handler
     * @param string $channel_id
     * @param bool $is_classic
     * @return array|null
     */
    public function do_show_channel_info($handler, $channel_id, $is_classic)
    {
        $channel_row = $this->get_channel_info($channel_id, false);
        if (empty($channel_row)) {
            return null;
        }

        $epg_urls = array();
        $epg_ids = self::make_epg_ids($channel_row);
        $engine = $this->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        if ($engine === ENGINE_JSON || $engine === ENGINE_COMBINED) {
            if (!empty($epg_ids)) {
                $day_start_ts = from_local_time_zone_offset(strtotime(date('Y-m-d')));
                $provider = $this->get_active_provider();
                foreach ($this->get_selected_json_sources() as $id) {
                    $config_preset = $this->get_config_preset($id);
                    if (empty($config_preset)) {
                        continue;
                    }
                    if (!empty($config_preset[EPG_JSON_PRESET_DOMAINS])) {
                        $domain = $this->get_json_source_domain($id);
                        $domain = empty($domain) ? current(array_keys($config_preset[EPG_JSON_PRESET_DOMAINS])) : $domain;
                        $config_preset[EPG_JSON_PRESET_DOMAIN] = $domain;
                    }

                    $epg_id = $this->json_epg_manager->check_and_update_epg_id($epg_ids, $config_preset);
                    $epg_url = Epg_Manager_Json::get_epg_url($config_preset, $day_start_ts, $epg_id);
                    if (empty($epg_url)) continue;

                    if (!empty($provider)) {
                        $epg_url = str_replace(MACRO_API, $provider->getApiUrl(), $epg_url);
                        $epg_url = $provider->replace_macros($epg_url);
                    }
                    $epg_urls[] = urldecode($epg_url);
                }
            }
        }

        if ($engine === ENGINE_XMLTV || $engine === ENGINE_COMBINED) {
            $all_sources = $this->get_xmltv_sources(XMLTV_SOURCE_ALL);
            $selected_sources = $this->get_selected_xmltv_ids();
            foreach ($selected_sources as $key) {
                $item = $all_sources->get($key);
                if (!empty($item)) {
                    $epg_urls[] = (empty($item[PARAM_NAME]) || $item[PARAM_NAME] == $item[PARAM_URI])
                        ? $item[PARAM_URI]
                        : "{$item[PARAM_NAME]} ({$item[PARAM_URI]})";
                }
            }
        }

        $epg_ids_str = implode(', ', $epg_ids);
        $defs = array();

        Control_Factory::add_vgap($defs, -20);
        $title = sprintf('%s (ID) %s', rtrim(TR::load('number'), ':'), TR::load('name'));
        $text = "{$channel_row[COLUMN_CH_NUMBER]} ({$channel_row[COLUMN_CHANNEL_ID]}) - '{$channel_row[COLUMN_TITLE]}'";
        if ($channel_row[COLUMN_TITLE] != $channel_row[COLUMN_SHOW_TITLE]) {
            $text .= " ({$channel_row[COLUMN_SHOW_TITLE]})";
        }
        // playlist values ('&' in a title, a url with a query) are escaped for the smart label markup
        Control_Factory::format_smart_label($defs, $title, $text, 120, true);
        Control_Factory::format_smart_label($defs, TR::load('group'), $channel_row[COLUMN_GROUP_ID], 120, true);
        Control_Factory::format_smart_label($defs, TR::load('archive'), $channel_row[COLUMN_ARCHIVE] . ' ' . TR::load('days'));
        Control_Factory::format_smart_label($defs, TR::load('adult'),
            ($channel_row[COLUMN_ADULT] || $this->get_group_adult($channel_row[COLUMN_GROUP_ID]) !== 0) ? TR::load('yes') : TR::load('no'));
        Control_Factory::format_smart_label($defs, 'EPG IDs:', $epg_ids_str, 105, true);

        if ($channel_row[COLUMN_TIMESHIFT] != 0) {
            Control_Factory::format_smart_label($defs, TR::load('time_shift'),
                $channel_row[COLUMN_TIMESHIFT] . ' ' . TR::load('hours'));
        }
        if ($channel_row[COLUMN_EPG_SHIFT] != 0) {
            $epg_shift = format_duration_minutes((int)$channel_row[COLUMN_EPG_SHIFT]);
            Control_Factory::format_smart_label($defs, TR::load('setup_epg_shift'), $epg_shift . ' ' . TR::load('hours'));
        }
        Control_Factory::add_vgap($defs, 15);

        $icon = $this->get_channel_picon($channel_row, $is_classic);
        Control_Factory::format_smart_label($defs, TR::load('icon'), $icon, 105, true);

        foreach ($epg_urls as $epg_url) {
            if (!empty($epg_url)) {
                Control_Factory::format_smart_label($defs, TR::load('epg_url'), $epg_url, 105, true);
            }
        }

        Control_Factory::add_vgap($defs, 15);

        try {
            $live_url = $this->generate_stream_url($channel_row, -1, true);
            Control_Factory::format_smart_label($defs, TR::load('live_url'), $live_url, 105, true);
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
        }

        if ($channel_row[COLUMN_ARCHIVE] > 0) {
            try {
                $archive_url = $this->generate_stream_url($channel_row, time() - 3600, true);
                Control_Factory::format_smart_label($defs, TR::load('archive_url'), $archive_url, 105, true);
            } catch (Exception $ex) {
                print_backtrace_exception($ex);
            }
        }

        $ext_params = safe_get_value($channel_row, COLUMN_EXT_PARAMS);
        $dune_params = $this->generate_dune_params($channel_id, json_decode($ext_params, true));
        if (!empty($dune_params)) {
            Control_Factory::add_vgap($defs, 15);
            Control_Factory::format_smart_label($defs, 'dune_params:', $dune_params, 105, true);
        }

        Control_Factory::add_vgap($defs, 15);
        Control_Factory::add_ok_button($defs, true);
        if ($is_classic) {
            Control_Factory::add_button($defs, $handler,
                GUI_EVENT_KEY_SUBTITLE, null, TR::t('show_epg'),
                null, Control_Factory::DLG_BUTTON_WIDTH, true);
        }

        return Action_Factory::show_dialog($defs, TR::t('channel_info_dlg'), Action_Factory::MAX_DLG_WIDTH);
    }

    /**
     * @param MediaURL $media_url
     * @param object $plugin_cookies
     * @return array|null
     */
    public function do_show_vod_info($media_url, $plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        $series = $this->get_vod_series_stream($media_url, $plugin_cookies);
        if (empty($series)) {
            return null;
        }

        $defs = array();
        Control_Factory::add_vgap($defs, -20);
        Control_Factory::format_smart_label($defs, TR::load('name'), $series[PluginVodSeriesInfo::name]);

        if (!empty($series['dune_params'])) {
            Control_Factory::add_vgap($defs, 10);
            Control_Factory::format_smart_label($defs, 'dune_params:', $series['dune_params']);
        }

        Control_Factory::format_smart_label($defs, TR::load('url'), htmlspecialchars($series['stream_url']));

        Control_Factory::add_vgap($defs, 30);
        Control_Factory::add_ok_button($defs, true);

        return Action_Factory::show_dialog($defs, TR::t('vod_info_dlg'), Action_Factory::MAX_DLG_WIDTH);
    }

    /**
     * @param MediaURL $media_url
     * @param object $plugin_cookies
     * @return array|null
     */
    public function do_show_vod_media_info($media_url, $plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        $series = $this->get_vod_series_stream($media_url, $plugin_cookies);
        if (empty($series)) {
            return null;
        }

        return $this->show_streams_info_dialog($series['stream_url']);
    }

    /**
     * Resolve the stream url of the series selected in the VOD info
     *
     * @param MediaURL $media_url
     * @param object $plugin_cookies
     * @return array|null series info extended with 'stream_url' (dune params stripped) and 'dune_params'
     */
    protected function get_vod_series_stream($media_url, $plugin_cookies)
    {
        if (!$this->ensure_vod_context()) {
            return null;
        }

        $vod_info = $this->vod->get_vod_info($media_url);
        if (empty($vod_info)) {
            return null;
        }

        $idx = $vod_info[PluginVodInfo::initial_series_ndx];
        $series = $vod_info[PluginVodInfo::series][$idx];
        $stream_url = $series[PluginVodSeriesInfo::playback_url];
        if (!$series[PluginVodSeriesInfo::playback_url_is_stream_url]) {
            hd_debug_print("NonStream Url: $stream_url");
            $stream_url = $this->vod->get_vod_stream_url($stream_url, $plugin_cookies);
        }

        $stream_url = strip_ts($stream_url);
        $series['dune_params'] = extract_dune_params($stream_url);
        $series['stream_url'] = strip_dune_params($stream_url);

        return $series;
    }

    /**
     * Show the streams detected by ffmpeg, or its log when nothing was detected
     *
     * @param string $stream_url
     * @return array|null
     */
    protected function show_streams_info_dialog($stream_url)
    {
        if (empty($stream_url)) {
            return null;
        }

        $streams = $this->get_streams_info($stream_url);
        $out = null;
        $title = '';
        if (!empty($streams['streams'])) {
            $out = $streams['streams'];
            $title = TR::load('stream');
        } else if (!empty($streams['log'])) {
            $out = $streams['log'];
        }

        if (empty($out)) {
            return null;
        }

        $defs = array();
        Control_Factory::add_vgap($defs, -20);
        Control_Factory::add_vgap($defs, 15);
        foreach ($out as $line) {
            Control_Factory::format_smart_label($defs, $title, $line);
        }

        Control_Factory::add_vgap($defs, 15);
        Control_Factory::add_ok_button($defs, true);

        return Action_Factory::show_dialog($defs, TR::t('media_info_dlg'), Action_Factory::MAX_DLG_WIDTH);
    }

    /**
     * @param User_Input_Handler $handler
     * @return array|null
     */
    public function do_show_subscription($handler)
    {
        hd_debug_print(null, true);

        $provider = $this->get_active_provider();
        if (is_null($provider)) {
            return null;
        }

        return $provider->GetInfoUI($handler);
    }

    /**
     * @return array|null
     */
    public function do_show_add_money()
    {
        hd_debug_print(null, true);

        $provider = $this->get_active_provider();
        if (is_null($provider)) {
            return null;
        }

        return $provider->GetPayUI();
    }

    /**
     * @return Hashed_Array<string, array>
     */
    public function get_active_sources()
    {
        hd_debug_print(null, true);

        $all_sources = $this->get_xmltv_sources(XMLTV_SOURCE_ALL);
        $selected_sources = $this->get_selected_xmltv_ids();
        $active_sources = new Hashed_Array();
        foreach ($selected_sources as $key) {
            $item = $all_sources->get($key);
            if ($item === null) continue;

            $item[PARAM_HASH] = Hashed_Array::hash($item[PARAM_URI]);
            $active_sources->set($key, $item);
        }

        return $active_sources;
    }

    /**
     * @return void
     */
    public function cleanup_stalled_locks()
    {
        hd_debug_print(null, true);
        $locks = Epg_Manager_Xmltv::get_any_index_locked();
        if ($locks === false) {
            return;
        }

        foreach ($locks as $lock) {
            hd_debug_print("Found stalled lock: $lock");

            $ar = explode('_', $lock);
            $pid = (int)end($ar);

            if ($pid !== 0 && !send_process_signal($pid, 0)) {
                hd_debug_print("Remove stalled lock: $lock");
                delete_directory($this->get_parameter(PARAM_EPG_CACHE_PATH) . $lock);
            } else {
                hd_debug_print("Process '$pid' still running for '$lock'");
            }
        }
    }

    /**
     * @return void
     */
    public function cleanup_active_xmltv_source()
    {
        $all_sources = $this->get_xmltv_sources_hashes(XMLTV_SOURCE_ALL);
        hd_debug_print('Load All XMLTV sources keys: ' . implode(',', $all_sources), true);

        $cur_sources = $this->get_selected_xmltv_ids();
        hd_debug_print('Load selected XMLTV sources keys: ' . implode(',', $cur_sources), true);

        // remove non-existing values from selected sources
        $removed_source = array_diff($cur_sources, $all_sources);
        if (!empty($removed_source)) {
            hd_debug_print('Removed source: ' . implode(',', $removed_source));
            foreach ($removed_source as $source) {
                $this->remove_selected_xmltv_id($source);
            }
        }
    }

    /**
     * @param bool $is_tv
     * @return bool
     */
    public function is_playlist_cache_expired($is_tv)
    {
        $cache_time = $is_tv ? PARAM_PLAYLIST_CACHE_TIME_IPTV : PARAM_PLAYLIST_CACHE_TIME_VOD;
        if ($is_tv) {
            // provider setup stores cache time for each provider playlist except the default one
            $provider = $this->get_active_provider();
            $pl_idx = is_null($provider) ? '' : $provider->GetPlaylistIptvId();
            if (!empty($pl_idx) && $pl_idx !== PARAM_DEFAULT_CONFIG_PLAYLIST_ID) {
                $cache_time .= "_$pl_idx";
            }
        }

        return $this->is_cache_expired($this->get_playlist_cache_filepath($is_tv), $this->get_setting($cache_time, 1));
    }

    /**
     * VOD playlist cache of the selected VOD context is expired
     *
     * @param string $base_name cache base name of the VOD playlist
     * @return bool
     */
    public function is_vod_cache_expired($base_name)
    {
        return $this->is_cache_expired($base_name, $this->get_vod_setting(PARAM_PLAYLIST_CACHE_TIME_VOD, 1));
    }

    /**
     * @param string $base_name cache base name: the playlist .m3u8 and its .db
     * @param int $cache_hours cache time, PHP_INT_MAX - the cache is always valid
     * @return bool
     */
    protected function is_cache_expired($base_name, $cache_hours)
    {
        if ($cache_hours === PHP_INT_MAX) {
            hd_debug_print("Playlist cache always valid");
            return false;
        }

        $m3u_file = $base_name . '.m3u8';
        $db_file = $base_name . '.db';

        if (!file_exists($m3u_file)) {
            hd_debug_print("Playlist cache '$m3u_file' is not exist");
            return true;
        }

        if (!file_exists($db_file)) {
            hd_debug_print("Database '$db_file' is not exist");
            return true;
        }

        $now = time();
        $mtime = filemtime($m3u_file);
        $cache_expired = $mtime + $cache_hours * 3600;
        if ($cache_expired > $now) {
            hd_debug_print("Playlist cache $m3u_file is not expired");
            return false;
        }

        hd_debug_print("Playlist cache $m3u_file expired " . ($now - $cache_expired) . " sec ago. Timestamp $mtime. Forcing reload");
        return true;
    }

    ////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
    ///

    /**
     * @param User_Input_Handler $handler
     * @return array
     */
    public function new_search($handler)
    {
        $search_text = $this->get_parameter(PARAM_LAST_TV_SEARCH);

        $defs = array();
        Control_Factory::add_text_field($defs, $handler, ACTION_NEW_SEARCH, '', $search_text, false,
            false, true, true, Control_Factory::DLG_MAX_CONTROLS_WIDTH, false, true);
        Control_Factory::add_vgap($defs, 500);
        return Action_Factory::show_dialog($defs, TR::t('tv_screen_search_channel'));
    }

    /**
     * @param User_Input_Handler $handler
     * @param string $search_text
     * @return array|null
     */
    public function do_search($handler, $search_text)
    {
        if (empty($search_text)) {
            return null;
        }

        $this->set_parameter(PARAM_LAST_TV_SEARCH, $search_text);

        $found = $this->search_channels($search_text);
        if (empty($found)) {
            return $this->show_search_not_found($handler);
        }

        $this->tv_search_found = array($search_text => $found);

        $params = array(self::PARAM_SEARCH_TEXT => $search_text);
        // UP/DOWN move the focus through the plugin: past the first or the last row of a page they turn the page;
        // P+/P- turn the page keeping the row. The dialog gets the P keys swapped: GUI_EVENT_KEY_P_PLUS comes from
        // the P- key of the remote
        $by_page = safe_merge_array($params, array(self::PARAM_SEARCH_BY_PAGE => 1));
        $actions = array(
            GUI_EVENT_KEY_UP => User_Input_Handler_Registry::create_action($handler, ACTION_SEARCH_RESULT_PAGE, null,
                safe_merge_array($params, array(self::PARAM_SEARCH_PAGE_DIR => -1))),
            GUI_EVENT_KEY_DOWN => User_Input_Handler_Registry::create_action($handler, ACTION_SEARCH_RESULT_PAGE, null,
                safe_merge_array($params, array(self::PARAM_SEARCH_PAGE_DIR => 1))),
            GUI_EVENT_KEY_P_PLUS => User_Input_Handler_Registry::create_action($handler, ACTION_SEARCH_RESULT_PAGE, null,
                safe_merge_array($by_page, array(self::PARAM_SEARCH_PAGE_DIR => -1))),
            GUI_EVENT_KEY_P_MINUS => User_Input_Handler_Registry::create_action($handler, ACTION_SEARCH_RESULT_PAGE, null,
                safe_merge_array($by_page, array(self::PARAM_SEARCH_PAGE_DIR => 1))),
        );

        return Action_Factory::show_dialog($this->get_search_result_defs($handler, $found, 0), TR::t('search'), 0, true,
            array(
                'initial_sel_ndx' => 0,
                'actions' => $actions,
                'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * UP/DOWN of the search result dialog. The keys in the actions map of a dialog replace its own navigation and
     * run_default does not bring it back there, so the plugin moves the focus itself: the page is set again with the
     * focus on the next or the previous channel; DOWN on the last row of a page opens the next page with the focus
     * on its first row, UP on the first row opens the previous page with the focus on its last row.
     * P+/P- (PARAM_SEARCH_BY_PAGE) open the next or the previous page with the focus on the same row, on the last
     * channel when the last page is shorter
     *
     * @param User_Input_Handler $handler
     * @param object $user_input
     * @return array|null
     */
    public function turn_search_result_page($handler, $user_input)
    {
        $search_text = (string)safe_get_value($user_input, self::PARAM_SEARCH_TEXT, '');
        if (isset($this->tv_search_found[$search_text])) {
            $found = $this->tv_search_found[$search_text];
        } else {
            $found = $this->search_channels($search_text);
            $this->tv_search_found = array($search_text => $found);
        }

        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_SEARCH_CHANNEL) !== 0) {
            return null;
        }

        $dir = (int)safe_get_value($user_input, self::PARAM_SEARCH_PAGE_DIR, 0) < 0 ? -1 : 1;
        $idx = (int)substr($control_id, strlen(self::CONTROL_SEARCH_CHANNEL));
        $count = count($found);
        if (safe_get_value($user_input, self::PARAM_SEARCH_BY_PAGE)) {
            $new_page = (int)floor($idx / self::SEARCH_CHANNELS_PER_PAGE) + $dir;
            if ($new_page < 0 || $new_page >= self::get_search_pages_count($count)) {
                // no page before the first or after the last one
                return null;
            }
            $new_idx = min($new_page * self::SEARCH_CHANNELS_PER_PAGE + $idx % self::SEARCH_CHANNELS_PER_PAGE, $count - 1);
        } else {
            $new_idx = $idx + $dir;
            if ($new_idx < 0 || $new_idx >= $count) {
                // the first or the last channel of the whole result
                return null;
            }
        }

        return Action_Factory::reset_controls(
            $this->get_search_result_defs($handler, $found, (int)floor($new_idx / self::SEARCH_CHANNELS_PER_PAGE)),
            null, $new_idx % self::SEARCH_CHANNELS_PER_PAGE);
    }

    /**
     * @param int $count number of the found channels
     * @return int
     */
    private static function get_search_pages_count($count)
    {
        return max(1, (int)ceil($count / self::SEARCH_CHANNELS_PER_PAGE));
    }

    /**
     * A page of the search result dialog: the channels with their icons are list buttons as in the search history
     * of the media library (Starnet_Vod_Search_Screen); the result is shown by pages so the list does not scroll,
     * moving past the first or the last row turns the page
     *
     * @param User_Input_Handler $handler
     * @param array $found channel rows
     * @param int $page
     * @return array
     */
    private function get_search_result_defs($handler, $found, $page)
    {
        $count = count($found);
        $pages = self::get_search_pages_count($count);
        $page = max(0, min($page, $pages - 1));

        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        foreach (array_slice($found, $page * self::SEARCH_CHANNELS_PER_PAGE, self::SEARCH_CHANNELS_PER_PAGE, true) as $idx => $channel_row) {
            $params = array('action_type' => 'apply', COLUMN_CHANNEL_ID => $channel_row[COLUMN_CHANNEL_ID]);
            $defs[] = array(
                GuiControlDef::name => self::CONTROL_SEARCH_CHANNEL . $idx,
                GuiControlDef::title => null,
                GuiControlDef::kind => GUI_CONTROL_BUTTON,
                GuiControlDef::params => array(
                    'button_caption_centered' => 'no',
                    'button_style' => 'smart_label',
                    'button_height' => Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT,
                ),
                GuiControlDef::specific_def => array(
                    GuiButtonDef::caption => '<gap width="10"/><icon width="' . self::SEARCH_ICON_WIDTH
                        . '" height="' . self::SEARCH_ICON_HEIGHT . '">'
                        . htmlspecialchars($this->get_channel_picon($channel_row, true), ENT_QUOTES, 'UTF-8')
                        . '</icon><gap width="15"/><text dy="0">'
                        . htmlspecialchars($channel_row[COLUMN_SHOW_TITLE], ENT_QUOTES, 'UTF-8') . '</text>',
                    GuiButtonDef::width => Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH,
                    GuiButtonDef::push_action => Action_Factory::close_dialog_and_run(
                        User_Input_Handler_Registry::create_action($handler, ACTION_JUMP_TO_CHANNEL_IN_GROUP, null, $params)),
                ),
            );
        }

        if ($pages > 1) {
            // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
            $missing = self::SEARCH_CHANNELS_PER_PAGE - min(self::SEARCH_CHANNELS_PER_PAGE, $count - $page * self::SEARCH_CHANNELS_PER_PAGE);
            if ($missing > 0) {
                Control_Factory::add_vgap($defs, $missing * Starnet_Vod_Search_Screen::DLG_ROW_STEP);
            }
        }

        return $defs;
    }

    /**
     * @param User_Input_Handler $handler
     * @return array
     */
    public function show_search_not_found($handler)
    {
        $defs = array();
        Control_Factory::add_multiline_label($defs, '', TR::t('tv_screen_not_found'), 6);
        Control_Factory::add_vgap($defs, 20);
        Control_Factory::add_custom_close_dialog_and_apply_button($defs, ACTION_SHOW_SEARCH_DLG,
            TR::t('new_search'), Control_Factory::DLG_BUTTON_WIDTH, $this->new_search($handler));

        return Action_Factory::show_dialog($defs, TR::t('search'));
    }

    /**
     * Visible channels whose name contains $search_text, in group and channel
     * order. Both the name the user gave the channel and the playlist name are
     * matched. A channel that sits in several groups is listed once, under the
     * first of them, or under each of them when $every_group is set.
     *
     * @param string $search_text
     * @param bool $every_group
     * @return array channel rows ({@see Dune_Default_Sqlite_Engine::ICON_ITEM_COLUMNS})
     *               with the group they were found in under COLUMN_GROUP_ID
     */
    public function search_channels($search_text, $every_group = false)
    {
        hd_debug_print("Search channel name: '$search_text'", true);

        $show_adult = $this->get_bool_setting(PARAM_SHOW_ADULT);
        $found = array();
        foreach ($this->get_groups_by_order($show_adult) as $group_row) {
            $group_id = $group_row[COLUMN_GROUP_ID];
            foreach ($this->get_channels_by_order($group_id, $show_adult, false, true) as $channel_row) {
                $channel_id = $channel_row[COLUMN_CHANNEL_ID];
                $key = $every_group ? $group_id . "\n" . $channel_id : $channel_id;
                if (isset($found[$key])) continue;

                if (mb_stripos($channel_row[COLUMN_SHOW_TITLE], $search_text, 0, 'UTF-8') === false
                    && mb_stripos($channel_row[COLUMN_TITLE], $search_text, 0, 'UTF-8') === false) {
                    continue;
                }

                hd_debug_print("found channel: '{$channel_row[COLUMN_SHOW_TITLE]}', id: $channel_id in group: '$group_id'", true);
                $channel_row[COLUMN_GROUP_ID] = $group_id;
                $found[$key] = $channel_row;
            }
        }

        return array_values($found);
    }

    /**
     * disable channels by pattern and remove it from order
     *
     * @param string $pattern
     * @param string $group_id
     * @param bool $is_regex
     * @return int
     */
    public function hide_channels_by_mask($pattern, $group_id, $is_regex = true)
    {
        hd_debug_print("Hide channels type: '$pattern' in group: '$group_id'");

        if ($is_regex) {
            // the mask comes straight from a user dialog: compile it once instead of letting
            // every channel raise its own warning and silently match nothing
            $mask = "#$pattern#";
            if (@preg_match($mask, '') === false) {
                hd_debug_print("Invalid channel mask: '$pattern'");
                return 0;
            }
        }

        $disabled_ids = array();
        $groups = array();
        foreach ($this->get_channels($group_id, PARAM_ENABLED) as $item) {
            if ($is_regex) {
                $add = preg_match($mask, $item[COLUMN_TITLE]);
            } else {
                $add = stripos($item[COLUMN_TITLE], $pattern) !== false;
            }

            if ($add) {
                $disabled_ids[] = $item[COLUMN_CHANNEL_ID];
            }
        }

        $cnt = count($disabled_ids);
        if ($cnt !== 0) {
            $this->set_channel_visible($disabled_ids, false);
            hd_debug_print("Total channels hidden: $cnt from groups: " . Sql_Wrapper::sql_make_list_from_keys($groups));
        }

        return $cnt;
    }

    /**
     * disable channels if HD vairant is present
     *
     * @param string $group_id
     * @return int
     */
    public function hide_sd_channels($group_id)
    {
        $disabled_ids = array();
        $groups = array();
        $rows = $this->get_channels($group_id, PARAM_ENABLED);
        // case-insensitive like the prefix check below, so 'Channel' and 'CHANNEL HD' end up next to each other
        usort($rows, function ($a, $b) {
            return strcasecmp($a[COLUMN_TITLE], $b[COLUMN_TITLE]);
        });
        $cnt = count($rows);
        for($i = 0; $i < $cnt; ++$i) {
            if (preg_match('#\sHD|\sFHD#', $rows[$i][COLUMN_TITLE])) continue;

            for ($j = $i + 1; $j < $cnt; ++$j) {
                $len = strlen($rows[$i][COLUMN_TITLE]);
                if (strncasecmp($rows[$i][COLUMN_TITLE], $rows[$j][COLUMN_TITLE], $len) !== 0) break;

                $add = preg_match('#^\sF?HD#', substr($rows[$j][COLUMN_TITLE], $len));
                if ($add) {
                    // no jump to $j: the rows between (another SD copy) are checked too
                    $disabled_ids[] = $rows[$i][COLUMN_CHANNEL_ID];
                    break;
                }
            }
        }

        $cnt = count($disabled_ids);
        if ($cnt !== 0) {
            $this->set_channel_visible($disabled_ids, false);
            hd_debug_print("Total channels hidden: $cnt from groups: " . Sql_Wrapper::sql_make_list_from_keys($groups));
        }

        return $cnt;
    }

    /**
     * Files of a playlist: its id followed by '.' or '_' (id.db, id_history.db, id_<image>). The id is quoted and
     * must end there, so the files of a playlist whose id starts with this one are not taken
     *
     * @param string $playlist_id
     * @return string
     */
    protected static function playlist_files_pattern($playlist_id)
    {
        return '/^' . preg_quote($playlist_id, '/') . '[._]/i';
    }

    /**
     * Remove all data for selected playlist
     * @param string $playlist_id
     * @param bool $remove_playlist
     * @return void
     */
    public function remove_playlist_data($playlist_id, $remove_playlist = false)
    {
        if (empty($playlist_id)) {
            return;
        }

        if ($remove_playlist) {
            $this->remove_playlist($playlist_id);
        }

        // remove settings
        foreach (glob_dir(get_data_path(), self::playlist_files_pattern($playlist_id)) as $file) {
            hd_debug_print("remove settings or orders db: $file", true);
            safe_unlink($file);
        }

        // history
        foreach (glob_dir($this->get_history_path(), self::playlist_files_pattern($playlist_id)) as $file) {
            hd_debug_print("remove history: $file", true);
            safe_unlink($file);
        }

        // clear cached images for selected id
        foreach (glob_dir(get_cached_image_path(), self::playlist_files_pattern($playlist_id)) as $file) {
            hd_debug_print("remove cached image: $file", true);
            safe_unlink($file);
        }

        // clear curl cache for selected id
        Curl_Wrapper::getInstance($playlist_id)->clear_cache();

        // clear playlist cache for selected id
        $this->clear_playlist_cache($playlist_id);
    }

    /**
     * @return bool
     */
    public function is_full_size_remote()
    {
        return !is_limited_apk() || $this->get_bool_parameter(PARAM_FULL_SIZE_REMOTE, false);
    }

    /**
     * @return array
     */
    public static function get_id_detect_mapper()
    {
        return array(
            CONTROL_DETECT_ID => TR::load('detect'),
            ATTR_CUID => TR::load('attribute_name__1', ATTR_CHANNEL_ID),
            ATTR_TVG_ID => TR::load('attribute_name__1', ATTR_TVG_ID),
            ATTR_TVG_NAME => TR::load('attribute_name__1', ATTR_TVG_NAME),
            ATTR_CHANNEL_NAME => TR::load('channel_name'),
            ATTR_CHANNEL_HASH => TR::load('hash_url')
        );
    }

    /**
     * @param string $filename
     * @return string
     * @throws Exception
     */
    public function collect_detect_info($filename)
    {
        $parser = new M3uParser();
        $parser->setPlaylistFile($filename, true);

        $db = new Sql_Wrapper(':memory:');
        if (!$db->is_valid()) {
            throw new Exception('Unable to create database');
        }

        $database_attached = $db->attachDatabase(':memory:', M3uParser::IPTV_DB);
        if ($database_attached === 0) {
            throw new Exception("Can't attach to database: " . M3uParser::IPTV_DB);
        }

        $entries_cnt = $parser->parseIptvPlaylist($db);
        if (!$entries_cnt) {
            throw new Exception(TR::load('err_empty_playlist'));
        }

        $table_name = M3uParser::CHANNELS_TABLE;
        $entries_cnt = (int)$db->query_value("SELECT COUNT(*) FROM $table_name;");

        $mapper_ops = Default_Dune_Plugin::get_id_detect_mapper();
        $stat = M3uParser::detectBestChannelId($db);

        $detect_info = TR::load('channels__1', $entries_cnt) . PHP_EOL;
        $max_dupes = $entries_cnt + 1;
        foreach ($mapper_ops as $key => $value) {
            if ($key === CONTROL_DETECT_ID) continue;
            if (!isset($stat[$key])) {
                $detect_info .= TR::load('duplicates__1', $value) . PHP_EOL;
                continue;
            }

            $detect_info .= TR::load('duplicates__2', $value, $stat[$key]) . PHP_EOL;
            if ($stat[$key] < $max_dupes) {
                $max_dupes = $stat[$key];
                $minkey = $key;
            }
        }

        $minkey =  empty($minkey) ? ATTR_CHANNEL_HASH : $minkey;
        hd_debug_print("Best ID: $minkey");
        $detect_info .= PHP_EOL . TR::load('selected__1', $mapper_ops[$minkey]) . PHP_EOL;

        return $detect_info;
    }

    /**
     * Generate EPG ID from epg_id, tvg_name and lower case of channel title.
     * The row may be a partial one (e.g. ICON_ITEM_COLUMNS), so a missing column is skipped.
     *
     * @param array $channel_row
     * @return array
     */
    public static function make_epg_ids($channel_row)
    {
        return array_filter(
            array_unique(
                array(
                    COLUMN_EPG_ID => safe_get_value($channel_row, COLUMN_EPG_ID, ''),
                    COLUMN_TVG_NAME => safe_get_value($channel_row, COLUMN_TVG_NAME, ''),
                    COLUMN_NAME => to_lower(safe_get_value($channel_row, COLUMN_TITLE, ''))
                )
            )
        );
    }

    /**
     * @param object $plugin_cookies
     * @param array|null $post_action
     * @param array|null $xmltv_ids
     * @return array|null
     */
    public function get_import_xmltv_logs_actions($plugin_cookies, $post_action = null, $xmltv_ids = null)
    {
        clearstatcache();

        if ($xmltv_ids === null) {
            $xmltv_ids = $this->get_selected_xmltv_ids();
        }

        $res = Epg_Manager_Xmltv::import_indexing_log($xmltv_ids);
        hd_debug_print("Import log result: $res", true);
        switch ($res) {
            case -1: // if no locks and no imports but has error
            case -2: // if import successful and no other active locks but some error occurred
                $attrs['timer'] = Action_Factory::timer(10000);
                $attrs['actions'] = array(GUI_EVENT_TIMER => Action_Factory::close_dialog());
                $attrs['dialog_params'] = array('frame_style' => DIALOG_FRAME_STYLE_GLASS);
                return Action_Factory::show_title_dialog(TR::t('err_load_xmltv_source'), Dune_Last_Error::get_last_error(LAST_ERROR_XMLTV),
                    $post_action, Action_Factory::DEF_DLG_WIDTH, $attrs);

            case 0:
                hd_debug_print('No imports', true);
                break;

            case 1:
            case 2:
                if ($res === 1) {
                    hd_debug_print('Logs imported. All indexing done', true);
                } else {
                    hd_debug_print('Logs imported. Some indexing in process', true);
                }

                $post_action = Action_Factory::invalidate_all_folders($plugin_cookies, null, $post_action);

                $delayed_queue = Epg_Manager_Xmltv::get_delayed_epg();
                if (!empty($delayed_queue)) {
                    Epg_Manager_Xmltv::clear_delayed_epg();
                    foreach ($delayed_queue as $channel_id) {
                        hd_debug_print("Refresh EPG for channel ID: $channel_id");
                        // the local date as a UTC midnight, the form the firmware passes to get_day_epg():
                        // get_day_epg() applies the time zone offset itself
                        $day_start_ts = strtotime(format_datetime('Y-m-d', time()) . ' UTC');
                        $day_epg = $this->get_day_epg($channel_id, $day_start_ts, $plugin_cookies);
                        $post_action = Action_Factory::update_epg($channel_id, true, $day_start_ts, $day_epg,
                            $post_action, $this->is_ext_epg_enabled() && !empty($day_epg));
                    }
                }

                $show_adult = $this->get_bool_setting(PARAM_SHOW_ADULT);
                $groups_order = $this->get_groups_by_order($show_adult);
                $channels_changed = array();
                $default_icon = $this->get_default_channel_icon(true);
                foreach ($groups_order as $group_row) {
                    $group_id = $group_row[COLUMN_GROUP_ID];
                    $channels_rows = $this->get_channels_by_order($group_id, $show_adult);
                    foreach ($channels_rows as $channel_row) {
                        $url = $this->get_channel_picon($channel_row, true);
                        if ($url === $default_icon) continue;

                        $channels_changed[] = array(
                            'id' => $channel_row[COLUMN_CHANNEL_ID],
                            'icon_url' => $url);
                    }
                }

                if (!empty($channels_changed) && is_delay_load_supported()) {
                    $post_action = Action_Factory::update_tv_info($channels_changed, $post_action);
                }

                return $post_action;

            default:
                break;
        }

        return null;
    }

    /**
     * Actions for the end of background xmltv indexing: takes the done marker written by the indexing script
     * (Epg_Manager_Xmltv::notify_indexing_done()) and imports the logs of the finished sources
     *
     * @param object $plugin_cookies
     * @return array|null null if no indexing finished since the last call
     */
    public function get_indexing_done_actions($plugin_cookies)
    {
        $hashes = Epg_Manager_Xmltv::take_indexing_done();
        if ($hashes === null) {
            return null;
        }

        hd_debug_print('Indexing finished: ' . implode(', ', $hashes));
        return $this->get_import_xmltv_logs_actions($plugin_cookies, null, empty($hashes) ? null : $hashes);
    }

    /**
     * Whether a screen timer has to keep running to take the end of background xmltv indexing itself. The shell
     * calls the plugin at the indexing end (Epg_Manager_Xmltv::notify_indexing_done()) only if ProIPTV is the
     * plugin of the TV section and not in playback, so the TV screens and the playback poll while a source is
     * indexed. A few ticks more after the last lock is gone: the script writes the done marker after its locks
     * are removed
     *
     * @return bool
     */
    public function is_indexing_poll_needed()
    {
        if (Epg_Manager_Xmltv::get_any_index_locked() !== false) {
            $this->indexing_poll_grace = 2;
            return true;
        }

        if ($this->indexing_poll_grace > 0) {
            $this->indexing_poll_grace--;
            return true;
        }

        return false;
    }

    /**
     * GUI_EVENT_TIMER of a TV folder screen: the end of background indexing, if any, and the timer re-armed
     * while a source is indexed (see is_indexing_poll_needed())
     *
     * @param object $plugin_cookies
     * @param array $action_map action map of the screen, the timer is set with it
     * @param array|null $action own action of the screen for the timer
     * @return array|null
     */
    public function get_indexing_poll_actions($plugin_cookies, $action_map, $action = null)
    {
        $actions = array();
        if ($this->is_indexing_poll_needed()) {
            $actions[] = Action_Factory::change_behaviour($action_map, self::INDEXING_POLL_MS);
        }

        $done_action = $this->get_indexing_done_actions($plugin_cookies);
        if ($done_action !== null) {
            $actions[] = $done_action;
        }

        if ($action !== null) {
            $actions[] = $action;
        }

        if (empty($actions)) {
            return null;
        }

        return count($actions) === 1 ? $actions[0] : Action_Factory::composite($actions);
    }

    /**
     * Called when first start url
     *
     * @param string $channel_id
     * @param int $archive_ts
     * @return void
     */
    public function push_tv_history($channel_id, $archive_ts)
    {
        hd_debug_print(null, true);
        $player_state = get_player_state_assoc();
        $state = safe_get_value($player_state, PLAYER_STATE);
        $event = safe_get_value($player_state, LAST_PLAYBACK_EVENT);
        if ($state !== null && $state !== PLAYER_STATE_NAVIGATOR && $event !== PLAYBACK_PCR_DISCONTINUITY) {
            hd_debug_print("Push history for channel_id $channel_id at time mark: $archive_ts", true);
            $this->playback_points[$channel_id] = $archive_ts;
        }
    }

    /**
     * Called when playing stop
     *
     * @param string|null $id
     * @return void
     */
    public function update_tv_history($id)
    {
        hd_debug_print(null, true);
        if ($id === null || !isset($this->playback_points[$id])) {
            return;
        }

        // update point for selected channel
        $player_state = get_player_state_assoc();
        $state = safe_get_value($player_state, PLAYBACK_STATE);
        $position = safe_get_value($player_state, PLAYBACK_POSITION, 0);
        if ($state !== PLAYBACK_PLAYING && $state !== PLAYBACK_STOPPED) {
            return;
        }

        if ($this->playback_points[$id] !== 0) {
            $archive_ts = $this->playback_points[$id] + $position;
        } else {
            $archive_ts = 0;
        }

        $list = array(COLUMN_CHANNEL_ID => $id, COLUMN_TIMESTAMP => $archive_ts, COLUMN_TIME_START => -1, COLUMN_TIME_END => -1);

        if ($archive_ts !== 0) {
            $prog_info = $this->get_epg_info($id, $archive_ts);
            if (isset($prog_info[PluginTvEpgProgram::start_tm_sec])) {
                $list[COLUMN_TIME_START] = $prog_info[PluginTvEpgProgram::start_tm_sec];
                $list[COLUMN_TIME_END] = $prog_info[PluginTvEpgProgram::end_tm_sec];
            }
        }

        $col = Sql_Wrapper::sql_make_list_from_keys($list);
        $val = Sql_Wrapper::sql_make_list_from_values($list);
        $query = sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO, self::TV_HISTORY_TABLE, $col, $val);

        /** @noinspection Annotator */
        $query .= sprintf('UPDATE %s SET %s WHERE %s=%s;',
            self::TV_HISTORY_TABLE, Sql_Wrapper::sql_make_set_list($list), COLUMN_CHANNEL_ID, Sql_Wrapper::sql_quote($id));
        $query .= sprintf('DELETE FROM %s WHERE ROWID NOT IN (SELECT ROWID FROM %s ORDER BY %s DESC LIMIT 7);',
            self::TV_HISTORY_TABLE, self::TV_HISTORY_TABLE, COLUMN_TIMESTAMP);
        $this->safe_sql_tv_history(SQL_EXEC_TRANSACTION, $query);

        unset($this->playback_points[$id]);

        hd_debug_print("Save history for channel_id $id at time mark: $archive_ts", true);
    }

    /**
     * @param string|null $error
     * @return bool
     */
    public static function send_log_to_developer(&$error = null)
    {
        $serial = get_serial_number();
        if (empty($serial)) {
            hd_debug_print('Unable to get DUNE serial.');
            $serial = 'XX-XX-XX-XX-XX';
        }
        $ver = HD::get_manifest_info_value('app_version');
        $ver = str_replace('.', '_', $ver);
        $timestamp = format_datetime('Ymd_His', time());
        $model = get_product_id();
        $zip_file_name = "proiptv_{$ver}_{$model}_{$serial}_$timestamp.zip";
        hd_debug_print("Prepare archive $zip_file_name for send");
        $zip_file = get_temp_path($zip_file_name);
        $apk_subst = getenv('FS_PREFIX');
        $plugin_name = get_plugin_name();

        $paths = array(
            get_temp_path('*.txt'),
            get_temp_path('*.log'),
            Default_Dune_Plugin::get_playlist_cache_path() . '*.m3u8',
            "$apk_subst/tmp/run/shell.log",
            "$apk_subst/tmp/run/shell.log.old",
        );

        if (file_exists("$apk_subst/D/dune_plugin_logs/$plugin_name.log")) {
            $paths[] = "$apk_subst/D/dune_plugin_logs/$plugin_name.*";
        }
        if (file_exists("$apk_subst/tmp/mnt/D/dune_plugin_logs/$plugin_name.log")) {
            $paths[] = "$apk_subst/tmp/mnt/D/dune_plugin_logs/$plugin_name.*";
        }
        if (file_exists("$apk_subst/tmp/run/$plugin_name.log")) {
            $paths[] = "$apk_subst/tmp/run/$plugin_name.*";
        }

        $plugin_backup = self::do_backup_settings(get_temp_path(), false);
        if ($plugin_backup === false) {
            $paths[] = get_data_path('*.settings');
        } else {
            $paths[] = $plugin_backup;
        }

        // the log dirs can be the same dir reached by different paths (/D is a link to /tmp/mnt/D), add each file once
        $files = array();
        foreach ($paths as $path) {
            foreach (glob($path) as $file) {
                if (is_file($file) && filesize($file) > 0) {
                    $real = realpath($file);
                    $files[$real === false ? $file : $real] = $file;
                }
            }
        }
        $files = array_values($files);

        $handle = false;
        $ret = false;
        try {
            $zip = new ZipArchive();
            $zip->open($zip_file, ZipArchive::CREATE);
            foreach ($files as $key => $file) {
                $zip->addFile($file, "$key." . basename($file));
            }
            $zip->close();

            $url = base64_decode('aHR0cHM6Ly9pcHR2LnByb2lwdHYuaW5mby91cGxvYWQv', true) . $zip_file_name;
            $handle = fopen($zip_file, 'rb');
            if (is_resource($handle)) {
                $curl_wrapper = Curl_Wrapper::getInstance();
                $curl_wrapper->set_options(array(CURLOPT_INFILE => $handle, CURLOPT_INFILESIZE => filesize($zip_file)));
                $curl_wrapper->set_send_headers(array('accept: */*', "Expect: 100-continue", 'Content-Type: application/zip'));
                $curl_wrapper->set_download_timeout(300);
                $result = $curl_wrapper->download_content($url);

                $http_code = Curl_Wrapper::get_http_code();
                $http_code_str = http_status_code_with_text($http_code);
                if ($result === false) {
                    $err_msg = "Fetch $url failed. HTTP error: $http_code_str (" . Curl_Wrapper::get_error_no() . ')';
                    throw new Exception($err_msg);
                }

                // download_content() already failed for the other non-2xx codes, 301 and 304 come here
                if ($http_code >= 300) {
                    $err_msg = "Fetch $url completed, but ignored. HTTP request ($http_code_str)";
                    throw new Exception($err_msg);
                }

                hd_debug_print('Log file sent');
                $ret = true;
            }
        } catch (Exception $ex) {
            hd_debug_print($ex->getMessage());
            $msg = ": Unable to upload log: " . $ex->getMessage();
            if ($error !== null) {
                $error = $msg;
            }
        }

        if (is_resource($handle)) {
            @fclose($handle);
        }
        safe_unlink($zip_file);

        return $ret;
    }

    /**
     * @param string $folder_path
     * @param bool $complete
     * @return bool|string
     */
    public static function do_backup_settings($folder_path, $complete = true)
    {
        $folder_path = get_paved_path($folder_path);

        hd_debug_print("Backup path: $folder_path");
        if ($complete) {
            $timestamp = format_datetime('Y-m-d_H-i', time());
            $zip_file_name = 'proiptv_backup_' . HD::get_manifest_info_value('app_version') . "_$timestamp.zip";
        } else {
            $zip_file_name = 'proiptv_backup.zip';
        }
        $zip_file = get_temp_path($zip_file_name);

        try {
            $zip = new ZipArchive();
            if ($zip->open($zip_file, ZipArchive::CREATE) !== true) {
                throw new Exception(TR::load('err_create_zip__1', $zip_file));
            }

            $rootPath = get_data_path();
            $ext = "\.db";
            foreach (glob_dir($rootPath, "/$ext/i") as $full_path) {
                if (file_exists($full_path)) {
                    $zip->addFile($full_path, basename($full_path));
                }
            }

            foreach (glob_dir('/config/', "/lcfg_proiptv_epg_.+\.txt/i") as $full_path) {
                if (file_exists($full_path)) {
                    $zip->addFile($full_path, basename($full_path));
                }
            }

            if ($complete) {
                $added_folders = array($rootPath . CACHED_IMAGE_SUBDIR, $rootPath . 'skin_backup');
                /** @var SplFileInfo[] $files */
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootPath),
                    RecursiveIteratorIterator::SELF_FIRST);

                foreach ($files as $file) {
                    if ($file->isDir()) continue;

                    $filePath = $file->getRealPath();
                    foreach ($added_folders as $folder) {
                        if (0 === strncmp($filePath, $folder, strlen($folder))) {
                            $relativePath = substr($filePath, strlen($rootPath));
                            $zip->addFile($filePath, $relativePath);
                        }
                    }
                }
            }

            if (!$zip->close()) {
                throw new Exception("Error create zip file: $zip_file " . $zip->getStatusString());
            }

            $backup_path = "$folder_path/$zip_file_name";
            if ($zip_file !== $backup_path && false === copy($zip_file, $backup_path)) {
                throw new Exception(TR::load('err_copy__2', $zip_file, $backup_path));
            }
        } catch (Exception $ex) {
            hd_debug_print(HD::get_storage_size(get_temp_path()));
            print_backtrace_exception($ex);
            return false;
        }

        clearstatcache();
        if ($zip_file !== $backup_path) {
            hd_print("unlink $zip_file");
            safe_unlink($zip_file);
        }

        return $backup_path;
    }

    /**
     * VOD class of the playlist: provider VOD if it is not disabled in the playlist settings,
     * standard m3u VOD for a VOD playlist
     *
     * @param string $playlist_id
     * @param api_default|null $provider provider of the playlist
     * @param bool $use_vod VOD is enabled in the playlist settings
     * @return string|null null if the playlist has no VOD
     */
    protected function get_vod_class_name($playlist_id, $provider, $use_vod)
    {
        if (!is_null($provider)) {
            return $use_vod ? $provider->get_vod_class() : null;
        }

        return $this->is_vod_playlist($playlist_id) ? 'vod_standard' : null;
    }

    /**
     * The active playlist has VOD. Checked by the playlist settings only, VOD is not loaded
     * (the playlist settings db must be inited)
     *
     * @return bool
     */
    public function has_vod_support()
    {
        $vod_class = $this->get_vod_class_name($this->get_active_playlist_id(), $this->get_active_provider(),
            $this->get_bool_setting(PARAM_USE_VOD));
        return !empty($vod_class);
    }

    /**
     * The playlist has VOD. Checked by the playlist settings only, VOD is not loaded and the provider is not asked
     *
     * @param string $playlist_id
     * @return bool
     */
    public function has_playlist_vod($playlist_id)
    {
        $provider = $this->get_provider($playlist_id);
        $use_vod = SwitchOnOff::to_bool($this->get_playlist_setting($playlist_id, PARAM_USE_VOD, SwitchOnOff::on));
        $vod_class = $this->get_vod_class_name($playlist_id, $provider, $use_vod);
        return !empty($vod_class);
    }

    /**
     * Selects VOD of the active playlist, it is loaded if it is not loaded yet.
     * Independent of the TV playlist, load_channels() does not load VOD.
     *
     * @param bool $force reload VOD, the query cache of the playlist is cleared
     * @return bool VOD is available
     */
    public function init_vod_context($force = false)
    {
        // the active playlist id is read from the params db: a fresh php process has none open yet
        $this->init_plugin();
        $playlist_id = $this->get_active_playlist_id();
        if (!$force && $this->vod_context !== null && $this->vod_context->playlist_id === $playlist_id) {
            return $this->vod_context->enabled;
        }

        hd_debug_print(null, true);

        // the settings db of the active playlist is shared with TV, it is already inited if TV is loaded
        $playlist_id = $this->get_active_playlist_id();
        if (is_null($this->sql_playlist_settings)
            || $this->sql_playlist_settings->get_db_path() !== get_data_path("$playlist_id.db")) {
            if (!$this->init_playlist_settings_db()) {
                return false;
            }
        }

        $context = $this->get_vod_context($playlist_id, $force);
        return !is_null($context) && $context->enabled;
    }

    /**
     * VOD context of the playlist, loaded on the first use. The context is selected: the VOD queries use its dbs.
     *
     * @param string $playlist_id
     * @param bool $force reload VOD, the query cache of the playlist is cleared if the playlist exists
     * @return Vod_Context|null null if the dbs of the playlist can't be opened
     */
    public function get_vod_context($playlist_id, $force = false)
    {
        if (!$force && isset($this->vod_contexts[$playlist_id])) {
            $this->select_vod_context($this->vod_contexts[$playlist_id]);
            return $this->vod_contexts[$playlist_id];
        }

        // the media library is reloaded by the user: its requests must not be answered from the query
        // cache. A stale id of a removed playlist must not clear or create an empty cache directory
        if ($force && $this->is_playlist_entry_exist($playlist_id)) {
            $this->clear_query_cache($playlist_id);
        }

        $this->drop_vod_context($playlist_id);
        $context = $this->create_vod_context($playlist_id);
        if (!is_null($context)) {
            $this->vod_contexts[$playlist_id] = $context;
        }

        return $context;
    }

    /**
     * Drops all VOD contexts, they are loaded again on the next use
     *
     * @return void
     */
    public function reset_vod_contexts()
    {
        foreach (array_keys($this->vod_contexts) as $playlist_id) {
            $this->drop_vod_context($playlist_id);
        }

        $this->unselect_vod_context();
    }

    /**
     * @override Dune_Default_Sqlite_Engine the VOD playlist db belongs to the selected VOD context
     * @param Sql_Wrapper|null $sql_vod
     * @return void
     */
    public function set_sql_vod($sql_vod)
    {
        parent::set_sql_vod($sql_vod);
        if ($this->vod_context !== null) {
            $this->vod_context->sql_vod = $sql_vod;
        }
    }

    /**
     * @param string $playlist_id
     * @return Vod_Context|null
     */
    protected function create_vod_context($playlist_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("Create VOD context for playlist: $playlist_id");

        if (!$this->is_playlist_entry_exist($playlist_id)) {
            hd_debug_print("Playlist $playlist_id is not exist");
            return null;
        }

        $context = new Vod_Context($playlist_id);
        if ($playlist_id === $this->get_active_playlist_id()) {
            $context->provider = $this->get_active_provider();
        } else {
            $context->provider = $this->get_provider($playlist_id);
            if (!is_null($context->provider)) {
                // the default domain, server, device and quality of a playlist that has never been active
                // are set as by init_playlist_settings_db(), the token request and the VOD url can use them
                $context->provider->check_config_values();
                if (!$context->provider->request_provider_token()) {
                    hd_debug_print("Can't get provider token");
                }
            }
        }

        // the active playlist settings db is shared with TV, another playlist uses its own
        if (is_null($this->sql_playlist_settings)
            || $this->sql_playlist_settings->get_db_path() !== get_data_path("$playlist_id.db")) {
            $context->sql_settings = $this->create_playlist_settings_db($playlist_id);
            if (!$context->sql_settings->is_valid()) {
                $context->close();
                return null;
            }
        }

        $sql_history = $this->open_vod_history_db($playlist_id, $context->provider);
        if ($sql_history === false) {
            $context->close();
            return null;
        }
        $context->sql_history = $sql_history;

        // the dbs are selected before the VOD class is created, its init and the VOD screens use them
        $this->select_vod_context($context);
        if ($sql_history !== null) {
            $this->upgrade_vod_history($playlist_id);
        }

        $use_vod = SwitchOnOff::to_bool($this->get_vod_setting(PARAM_USE_VOD, SwitchOnOff::on));
        $vod_class = $this->get_vod_class_name($playlist_id, $context->provider, $use_vod);
        if (!empty($vod_class)) {
            hd_debug_print("Using VOD: $vod_class");
            $context->vod = new $vod_class($this);
            $context->vod->set_playlist_id($playlist_id);
            $this->vod = $context->vod;
            $context->enabled = $context->vod->init_vod($context->provider);
            $this->vod_enabled = $context->enabled;
            $context->vod->init_vod_screens();
            hd_debug_print('VOD enabled: ' . SwitchOnOff::to_def($context->enabled));
        }

        return $context;
    }

    /**
     * The VOD queries use the dbs of the context
     *
     * @param Vod_Context $context
     * @return void
     */
    protected function select_vod_context($context)
    {
        $this->vod_context = $context;
        $this->vod = $context->vod;
        $this->vod_enabled = $context->enabled;
        $this->set_vod_dbs($context->sql_vod, $context->sql_history, $context->sql_settings);
        Vod_Context::$selected_playlist_id = $context->playlist_id;
    }

    /**
     * @return void
     */
    protected function unselect_vod_context()
    {
        $this->vod_context = null;
        $this->vod = null;
        $this->vod_enabled = false;
        $this->set_vod_dbs(null, null, null);
        Vod_Context::$selected_playlist_id = null;
    }

    /**
     * The selected VOD context is used (the playback of a movie of any playlist),
     * the active playlist VOD is loaded if none is selected (a fresh php process)
     *
     * @return bool VOD is available
     */
    protected function ensure_vod_context()
    {
        if ($this->vod_context !== null) {
            return $this->vod_context->enabled;
        }

        return $this->init_vod_context();
    }

    /**
     * @param string $playlist_id
     * @return void
     */
    protected function drop_vod_context($playlist_id)
    {
        if (!isset($this->vod_contexts[$playlist_id])) {
            return;
        }

        $context = $this->vod_contexts[$playlist_id];
        unset($this->vod_contexts[$playlist_id]);
        if ($this->vod_context === $context) {
            $this->unselect_vod_context();
        }
        $context->close();
    }

    /**
     * @inheritDoc
     */
    protected function get_screen_by_url(MediaURL $media_url)
    {
        // the folders of a VOD screen belong to the playlist from the media url
        $screen_id = safe_get_value($media_url, PARAM_SCREEN_ID);
        if (in_array($screen_id, self::$vod_screen_ids, true)) {
            $this->select_vod_playlist(safe_get_value($media_url, PARAM_PLAYLIST_ID));

            // the media library opens as the catalog instead of the category list, the url stays the same
            if ($screen_id === Starnet_Vod_Category_List_Screen::ID
                && $this->vod !== null
                && safe_get_value($media_url, 'category_id') === VOD_GROUP_ID
                && $this->is_vod_rows_enabled()) {
                return $this->get_screen_by_id(Starnet_Vod_Catalog_Screen::ID);
            }
        }

        return parent::get_screen_by_url($media_url);
    }

    /**
     * The rows view (catalog, rows of movies) instead of the classic VOD screens: r25+ and the media library
     * is opened from the strip of the TV section (see Starnet_Vod_Libraries_Screen::open_epf_library()), or the
     * search is started from its catalog or by Play in apps with NewUI on. The classic entries (the VOD group of
     * the TV list, the media libraries entry point and the search from its menu) turn it off and keep the
     * classic screens.
     *
     * @return bool
     */
    public function is_vod_rows_enabled()
    {
        return is_r25_or_higher() && $this->get_bool_parameter(PARAM_VOD_ROWS_MODE, false);
    }

    /**
     * Whether the VOD screens use the rows view, see is_vod_rows_enabled()
     *
     * @param bool $enabled
     * @return void
     */
    public function set_vod_rows_mode($enabled)
    {
        hd_debug_print('VOD rows mode: ' . SwitchOnOff::to_def($enabled), true);
        $this->set_bool_parameter(PARAM_VOD_ROWS_MODE, $enabled);
    }

    /**
     * Id of the epfs file of the media library: the TV section shows every media library by its own file,
     * the top menu strip of the shell (rows_menu_config.json) switches the section to it
     *
     * @param string $playlist_id
     * @return string
     */
    public static function make_vod_epf_id($playlist_id)
    {
        return self::VOD_EPF_PREFIX . $playlist_id;
    }

    /**
     * @param string $epf_id
     * @return string|null playlist id of the media library epfs, null for any other epfs or media url
     */
    public static function get_vod_epf_playlist_id($epf_id)
    {
        if (!is_string($epf_id) || strncmp($epf_id, self::VOD_EPF_PREFIX, strlen(self::VOD_EPF_PREFIX)) !== 0) {
            return null;
        }

        $playlist_id = substr($epf_id, strlen(self::VOD_EPF_PREFIX));
        return $playlist_id === '' ? null : $playlist_id;
    }

    /**
     * Media libraries in the shown order: playlist id => 1 shown, 0 hidden.
     * The saved order first, a media library that is not saved yet (a new playlist) is shown at the end;
     * the saved ones that have no VOD anymore are dropped
     *
     * @return array
     */
    public function get_vod_libraries_view_config()
    {
        $vod_ids = array();
        foreach ($this->get_all_playlists_ids() as $playlist_id) {
            if ($this->has_playlist_vod($playlist_id)) {
                $vod_ids[] = $playlist_id;
            }
        }
        $has_vod = array_flip($vod_ids);

        $cfg = array();
        $saved = json_decode($this->get_parameter(PARAM_VOD_LIBRARIES_VIEW, ''), true);
        if (is_array($saved)) {
            foreach ($saved as $playlist_id => $shown) {
                $playlist_id = (string)$playlist_id;
                if (isset($has_vod[$playlist_id])) {
                    $cfg[$playlist_id] = $shown ? 1 : 0;
                }
            }
        }

        foreach ($vod_ids as $playlist_id) {
            if (!isset($cfg[$playlist_id])) {
                $cfg[$playlist_id] = 1;
            }
        }

        return $cfg;
    }

    /**
     * Selects VOD of the playlist, it is loaded if it is not loaded yet
     *
     * @param string|null $playlist_id null - the active playlist (a media url made before the VOD contexts)
     * @return bool VOD is available
     */
    public function select_vod_playlist($playlist_id)
    {
        // the active playlist id is read from the params db: a fresh php process has none open yet
        $this->init_plugin();
        if (empty($playlist_id) || $playlist_id === $this->get_active_playlist_id()) {
            return $this->init_vod_context();
        }

        if ($this->vod_context !== null && $this->vod_context->playlist_id === $playlist_id) {
            return $this->vod_context->enabled;
        }

        hd_debug_print("Select VOD of playlist: $playlist_id");
        $context = $this->get_vod_context($playlist_id);
        return !is_null($context) && $context->enabled;
    }

    /**
     * VOD screens are created with the VOD context: a fresh php process or a playlist change has none yet
     *
     * @inheritDoc
     */
    protected function get_screen_by_id($screen_id)
    {
        if ($this->vod === null && in_array($screen_id, self::$vod_screen_ids, true)) {
            hd_debug_print("VOD screen '$screen_id' requested, load VOD");
            $this->init_vod_context();
        }

        return parent::get_screen_by_id($screen_id);
    }

    //////////////////////////////////////////////////////////////////
    /// protected methods

    /**
     * @param string $playlist_id
     * @return void
     */
    protected function upgrade_settings($playlist_id)
    {
        $settings_path = get_data_path("$playlist_id.settings");
        if (!file_exists($settings_path)) {
            return;
        }

        hd_debug_print("Load (PLUGIN_SETTINGS): $playlist_id.settings");
        $plugin_settings = HD::get_items($settings_path, true, false);

        // convert old settings
        if (array_key_exists('cur_xmltv_sources', $plugin_settings)) {
            $active_sources = $plugin_settings['cur_xmltv_sources'];
            hd_debug_print('convert active sources from hashed array: ' . $active_sources, true);
            $active_sources = $active_sources->get_keys();
            $plugin_settings[PARAM_SELECTED_XMLTV_SOURCES] = $active_sources;
            unset($plugin_settings['cur_xmltv_sources']);
        }

        if (array_key_exists('cur_xmltv_key', $plugin_settings)) {
            $plugin_settings[PARAM_SELECTED_XMLTV_SOURCES][] = $plugin_settings['cur_xmltv_key'];
            unset($plugin_settings['cur_xmltv_key']);
        }

        // Move old parameters show groups to settings
        $move_parameters = array(PARAM_SHOW_ALL, PARAM_SHOW_FAVORITES, PARAM_SHOW_HISTORY);
        foreach ($move_parameters as $parameter) {
            if (!array_key_exists($parameter, $plugin_settings)) {
                $plugin_settings[$parameter] = SwitchOnOff::to_def($this->get_bool_parameter($parameter));
            }
        }

        // remove obsolete settings
        $removed_settings = array('epg_cache_ttl', 'epg_cache_ttl', 'force_http', 'epg_cache_type', 'cur_xmltv_source');
        foreach ($removed_settings as $parameter) {
            if (array_key_exists($parameter, $plugin_settings)) {
                unset($plugin_settings[$parameter]);
            }
        }

        foreach ($plugin_settings as $key => $param) {
            hd_debug_print("$key => '" . (is_array($param) ? json_format_unescaped($param) : $param) . "'", true);
        }

        // Move settings to db
        $query = '';
        foreach ($plugin_settings as $key => $value) {
            $type = gettype($value);
            if ($type === 'object' || $type === 'array') continue;
            if ($type === 'NULL') {
                $type = 'string';
                $value = '';
            }
            if ($key !== PARAM_DUNE_PARAMS) {
                $query .= sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO_3, self::SETTINGS_TABLE,
                COLUMN_NAME, COLUMN_VALUE, COLUMN_TYPE,
                    Sql_Wrapper::sql_quote($key), Sql_Wrapper::sql_quote($value), Sql_Wrapper::sql_quote($type));
            }
            unset($plugin_settings[$key]);
        }
        $this->safe_sql_playlist_settings(SQL_EXEC_TRANSACTION, $query);

        // Move epg_playlist, selected_xmltv_sources, channel_zoom, channel_player to tables
        foreach ($plugin_settings as $key => $value) {
            $type = gettype($value);
            if ($type !== 'object' && $type !== 'array') continue;

            if ($key === PARAM_EPG_PLAYLIST) {
                hd_debug_print("Convert 'epg_playlist' to 'playlist_xmltv' table");
                /** @var Named_Storage $v */
                foreach ($value as $k => $v) {
                    $list = array(
                        COLUMN_HASH => $k,
                        COLUMN_TYPE => (empty($v->type) ? PARAM_LINK : $v->type),
                        COLUMN_NAME => $v->name,
                        COLUMN_URI => $v->params[PARAM_URI],
                        COLUMN_CACHE => (isset($v->params[PARAM_CACHE]) ? $v->params[PARAM_CACHE] : XMLTV_CACHE_AUTO),
                    );

                    $this->set_xmltv_source_parameters($list, true);
                }
                unset($plugin_settings[PARAM_EPG_PLAYLIST]);
            } else if ($key === PARAM_SELECTED_XMLTV_SOURCES) {
                hd_debug_print("Convert 'selected_xmltv_sources' to 'selected_xmltv' table");
                foreach ($value as $hash) {
                    $this->add_selected_xmltv_id($hash);
                }
                unset($plugin_settings[PARAM_SELECTED_XMLTV_SOURCES]);
            } else if ($key === 'channels_zoom' || $key === 'channel_player') {
                // obsolete
                unset($plugin_settings[$key]);
            } else if ($key === PARAM_DUNE_PARAMS) {
                hd_debug_print("Move 'dune_params' to playlist parameter");
                $dune_params_str = dune_params_array_to_string($value);
                if (!empty($dune_params_str)) {
                    $params[PARAM_DUNE_PARAMS] = $dune_params_str;
                    $this->set_playlist_parameters($playlist_id, $params);
                }
                unset($plugin_settings[PARAM_DUNE_PARAMS]);
            }
        }

        // move group icons from settings to db (for old plugin settings)
        if (array_key_exists(PARAM_GROUPS_ICONS, $plugin_settings)) {
            unset($plugin_settings[PARAM_GROUPS_ICONS]);
        }

        if (empty($plugin_settings)) {
            hd_debug_print("Remove settings: $settings_path");
            safe_unlink($settings_path);
        } else {
            foreach ($plugin_settings as $key => $value) {
                hd_debug_print("!!!!! Setting $key is not imported: " . $value);
            }
        }

        $tokens = array(PARAM_TOKEN => "$playlist_id.token",
            PARAM_REFRESH_TOKEN => "$playlist_id.refresh_token",
            PARAM_SESSION_ID => "{$playlist_id}_session_id");
        foreach ($tokens as $key => $value) {
            // the file name from the list: '{id}_session_id' is not '{id}.session_id'
            $token_path = get_data_path($value);
            if (file_exists($token_path)) {
                hd_debug_print("Move '$key' to 'cookies' table");
                $query = sprintf('INSERT INTO %s (%s,%s,%s) VALUES(%s,%s,%s);', self::COOKIES_TABLE,
                COLUMN_PARAM, COLUMN_VALUE, COLUMN_TIMESTAMP,
                    Sql_Wrapper::sql_quote($key), Sql_Wrapper::sql_quote(file_get_contents($token_path)), filemtime($token_path));
                $this->safe_sql_playlist_settings(SQL_EXEC, $query);
                hd_debug_print("Remove cookie: $token_path");
                safe_unlink($token_path);
            }
        }
    }

    /**
     * Convert obsolete 'use_picons' setting to 'picons_source' list
     *
     * @return void
     */
    protected function upgrade_picons_source()
    {
        $use_picons = $this->get_setting(PARAM_USE_PICONS, '');
        if ($use_picons === '') {
            return;
        }

        switch ($use_picons) {
            case XMLTV_PICONS:
                $sources = array(XMLTV_PICONS);
                break;
            case COMBINED_PICONS:
                $sources = array(PLAYLIST_PICONS, XMLTV_PICONS);
                break;
            case COMBINED_PICONS2:
                $sources = array(XMLTV_PICONS, PLAYLIST_PICONS);
                break;
            default:
                $sources = array(PLAYLIST_PICONS);
        }

        $picons_source = implode(',', $sources);
        hd_debug_print("Convert '" . PARAM_USE_PICONS . "' => '$use_picons' to '" . PARAM_PICONS_SOURCE . "' => '$picons_source'");
        $this->set_setting(PARAM_PICONS_SOURCE, $picons_source);
        $this->remove_setting(PARAM_USE_PICONS);
    }

    /**
     * @param string $playlist_id
     * @return void
     */
    protected function upgrade_orders($playlist_id)
    {
        $plugin_orders_name = $this->make_base_name(PLUGIN_ORDERS, $playlist_id);
        $orders_file = get_data_path("$plugin_orders_name.settings");
        if (!file_exists($orders_file)) {
            return;
        }

        hd_debug_print("Load (PLUGIN_ORDERS): $plugin_orders_name.settings");
        $plugin_orders = HD::get_items($orders_file, true, false);
        foreach ($plugin_orders as $key => $param) {
            hd_debug_print("$key => '" . (is_array($param) ? json_format_unescaped($param) : $param) . "'", true);
        }

        // Current group icons in the orders settings
        if (isset($plugin_orders[PARAM_GROUPS_ICONS])){
            // get group icons from orders
            unset($plugin_orders[PARAM_GROUPS_ICONS]);
        }

        $groups_info_table = self::get_table_name(GROUPS_INFO);
        // move groups order to database
        if (isset($plugin_orders[PARAM_GROUPS_ORDER]) && $plugin_orders[PARAM_GROUPS_ORDER]->size() !== 0) {
            hd_debug_print("Move 'group_orders' to 'groups' db table");
            $groups_order_table = self::get_table_name(GROUPS_ORDER);
            $info_rows = array();
            $order_rows = array();
            foreach ($plugin_orders[PARAM_GROUPS_ORDER] as $group_id) {
                $info_rows[] = array(
                    COLUMN_GROUP_ID => $group_id,
                    COLUMN_TITLE => $group_id,
                    COLUMN_ICON => DEFAULT_GROUP_ICON,
                    COLUMN_ADULT => (int)M3uParser::is_adult_group($group_id),
                );
                $order_rows[] = array(COLUMN_GROUP_ID => $group_id);
            }
            $this->safe_sql_playlist(SQL_BULK_INSERT, Sql_Wrapper::INSERT_OR_IGNORE, $groups_info_table,
                array(COLUMN_GROUP_ID, COLUMN_TITLE, COLUMN_ICON, COLUMN_ADULT), $info_rows);
            $this->safe_sql_playlist(SQL_BULK_INSERT, Sql_Wrapper::INSERT_OR_IGNORE, $groups_order_table,
                array(COLUMN_GROUP_ID), $order_rows);

            unset($plugin_orders[PARAM_GROUPS_ORDER]);
        }

        // move disabled groups to database
        if (isset($plugin_orders[PARAM_DISABLED_GROUPS]) && $plugin_orders[PARAM_DISABLED_GROUPS]->size() !== 0) {
            hd_debug_print("Move 'disabled_group' orders to 'groups' db table");
            $rows = array();
            foreach ($plugin_orders[PARAM_DISABLED_GROUPS] as $group_id) {
                $rows[] = array(
                    COLUMN_GROUP_ID => $group_id,
                    COLUMN_TITLE => $group_id,
                    COLUMN_ICON => DEFAULT_GROUP_ICON,
                    COLUMN_DISABLED => true,
                    COLUMN_ADULT => M3uParser::is_adult_group($group_id),
                );
            }
            $this->safe_sql_playlist(SQL_BULK_INSERT, Sql_Wrapper::INSERT_OR_IGNORE, $groups_info_table,
                array(COLUMN_GROUP_ID, COLUMN_TITLE, COLUMN_ICON, COLUMN_DISABLED, COLUMN_ADULT), $rows);
            unset($plugin_orders[PARAM_DISABLED_GROUPS]);
        }

        // create known_channels db if not exist and import old orders settings
        $channels_info_table = self::get_table_name(CHANNELS_INFO);
        if (isset($plugin_orders[PARAM_KNOWN_CHANNELS]) && $plugin_orders[PARAM_KNOWN_CHANNELS]->size() !== 0) {
            hd_debug_print("Move 'known_channels' to 'channels' db table");
            $rows = array();
            foreach ($plugin_orders[PARAM_KNOWN_CHANNELS] as $channel_id => $title) {
                $rows[] = array(
                    COLUMN_CHANNEL_ID => $channel_id,
                    COLUMN_TITLE => $title,
                    COLUMN_SHOW_TITLE => $title,
                    COLUMN_CHANGED => false,
                );
            }
            $this->safe_sql_playlist(SQL_BULK_INSERT, Sql_Wrapper::INSERT_OR_IGNORE, $channels_info_table,
                array(COLUMN_CHANNEL_ID, COLUMN_TITLE, COLUMN_SHOW_TITLE, COLUMN_CHANGED), $rows);
            unset($plugin_orders[PARAM_KNOWN_CHANNELS]);
        }

        if (isset($plugin_orders[PARAM_DISABLED_CHANNELS]) && $plugin_orders[PARAM_DISABLED_CHANNELS]->size() !== 0) {
            hd_debug_print("Move 'disabled_channels' to 'channels' db table");
            $where = Sql_Wrapper::sql_make_where_clause($plugin_orders[PARAM_DISABLED_CHANNELS]->get_order(), COLUMN_CHANNEL_ID);
            $query = sprintf('UPDATE %s SET %s=%d WHERE %s;', $channels_info_table, COLUMN_DISABLED, TRUE, $where);
            $this->safe_sql_playlist(SQL_EXEC, $query);
            unset($plugin_orders[PARAM_DISABLED_CHANNELS]);
        }

        foreach ($plugin_orders as $order_name => $order) {
            $table_name = self::get_table_name($order_name);
            hd_debug_print("Move '$order_name' channels orders to $table_name db table");
            $this->safe_sql_playlist(SQL_EXEC, sprintf(self::CREATE_ORDERED_TABLE, $table_name, COLUMN_CHANNEL_ID));
            $rows = array();
            foreach ($order as $channel_id) {
                $rows[] = array(COLUMN_CHANNEL_ID => $channel_id);
            }
            $this->safe_sql_playlist(SQL_BULK_INSERT, Sql_Wrapper::INSERT_OR_IGNORE, $table_name, array(COLUMN_CHANNEL_ID), $rows);
            unset($plugin_orders[$order_name]);
        }

        if (empty($plugin_orders)) {
            hd_debug_print("Remove orders: $orders_file");
            safe_unlink($orders_file);
        } else {
            HD::put_data_items("$plugin_orders_name.settings", $plugin_orders, false);
            foreach ($plugin_orders as $key => $value) {
                hd_debug_print("!!!!! Order $key is not imported: " . $value);
            }
        }
    }

    /**
     * @return void
     */
    protected function upgrade_tv_history()
    {
        $tv_history_name = $this->get_history_path() . $this->make_base_name(PARAM_TV_HISTORY_ITEMS);
        if (!file_exists($tv_history_name)) {
            return;
        }
        $points = HD::get_items($tv_history_name);
        hd_debug_print("Load (PLUGIN TV HISTORY) from: $tv_history_name", true);
        $query = '';
        foreach ($points as $key => $item) {
            $query .= sprintf("INSERT OR IGNORE INTO %s (%s,%s,%s) VALUES (%s,%d, '');", self::TV_HISTORY_TABLE,
                COLUMN_CHANNEL_ID, COLUMN_TIMESTAMP, COLUMN_PROGRAM_TITLE, Sql_Wrapper::sql_quote($key), (int)$item);
        }
        $query .= sprintf("DELETE FROM %s WHERE ROWID NOT IN (SELECT ROWID FROM %s ORDER BY %s DESC LIMIT 7);",
            self::TV_HISTORY_TABLE, self::TV_HISTORY_TABLE, COLUMN_TIMESTAMP);
        $this->safe_sql_tv_history(SQL_EXEC_TRANSACTION, $query);
        hd_debug_print("Remove TV History: $tv_history_name");
        HD::erase_items($tv_history_name);
    }

    /**
     * Moves the old VOD history of the playlist to the dbs of the selected VOD context
     *
     * @param string $playlist_id
     * @return void
     */
    protected function upgrade_vod_history($playlist_id)
    {
        // vod history is only one per playlist
        $vod_history_filename = $this->get_history_path() . $this->make_base_name('history', $playlist_id) . ".settings";
        if (!file_exists($vod_history_filename)) {
            return;
        }
        hd_debug_print("Load (PLUGIN VOD HISTORY): $vod_history_filename");
        /** @var array $history */
        $history = HD::get_items($vod_history_filename, true, false);
        if (isset($history[VOD_HISTORY]) && $history[VOD_HISTORY]->size() !== 0) {
            hd_debug_print("Move '" . VOD_HISTORY . "' to 'vod_history' db table");
            $query = '';
            /** @var array $param */
            foreach ($history[VOD_HISTORY] as $movie_id => $param) {
                hd_debug_print("$movie_id => '" . (is_array($param) ? json_format_unescaped($param) : $param) . "'", true);
                $q_movie_id = Sql_Wrapper::sql_quote($movie_id);
                /** @var History_Item $item */
                foreach ($param as $series_id => $item) {
                    $q_series_id = Sql_Wrapper::sql_quote($series_id);
                    $watched = (int)$item->watched;
                    $query .= sprintf('INSERT OR IGNORE INTO %s (%s,%s,%s,%s,%s,%s) VALUES (%s,%s,%s,%s,%s,%s);', self::VOD_HISTORY_TABLE,
                        COLUMN_MOVIE_ID, COLUMN_SERIES_ID, COLUMN_WATCHED, COLUMN_POSITION, COLUMN_DURATION, COLUMN_TIMESTAMP,
                        $q_movie_id, $q_series_id, $watched, $item->position, $item->duration, $item->date);
                }
            }
            $this->safe_sql_vod_history(SQL_EXEC_TRANSACTION, $query);
            unset($history[VOD_HISTORY]);
        }

        $query = '';
        foreach (array(VOD_FILTER_LIST, VOD_SEARCH_LIST) as $list) {
            if (!isset($history[$list]) || $history[$list]->size() === 0) continue;

            $table_name = self::get_table_name($list);
            hd_debug_print("Move '$list' to '$table_name' db table");

            foreach ($history[$list]->get_order() as $value) {
                $q_item = Sql_Wrapper::sql_quote($value);
                $query .= sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO, $table_name, COLUMN_ITEM, $q_item);
            }

            unset($history[$list]);
        }

        // the VOD filter and search lists are in the playlist settings db
        if (!empty($query)) {
            $this->safe_sql_vod_settings(SQL_EXEC_TRANSACTION, $query);
        }
    }

    /**
     * @return bool
     */
    protected function init_tv_history_db()
    {
        hd_debug_print(null, true);

        $tv_history_db = $this->get_history_path() . $this->make_base_name(TV_HISTORY, null, false) . ".db";
        // load to tv_history db. if db not exist it will be created
        $this->sql_tv_history = new Sql_Wrapper($tv_history_db);
        if (!$this->sql_tv_history->is_valid()) {
            hd_debug_print("Tv history db '$tv_history_db' is not valid!");
            return false;
        }

        // create tv history table
        $query = sprintf(self::CREATE_TV_HISTORY_TABLE, self::TV_HISTORY_TABLE);
        $this->safe_sql_tv_history(SQL_EXEC, $query);

        if (!$this->safe_sql_tv_history(SQL_IS_COLUMN_EXISTS, self::TV_HISTORY_TABLE, COLUMN_TIME_START)) {
            $query = sprintf(Sql_Wrapper::ALTER_TABLE_ADD_INT_COLUMN, self::TV_HISTORY_TABLE, COLUMN_TIME_START);
            $query .= sprintf(Sql_Wrapper::ALTER_TABLE_ADD_INT_COLUMN, self::TV_HISTORY_TABLE, COLUMN_TIME_END);
            $this->safe_sql_tv_history(SQL_EXEC_TRANSACTION, $query);
        }

        // tv history is per playlist or per provider playlist
        $this->upgrade_tv_history();
        hd_debug_print("Tv history db '$tv_history_db' inited!");
        return true;
    }

    /**
     * VOD history db of the playlist
     *
     * @param string $playlist_id
     * @param api_default|null $provider provider of the playlist
     * @return Sql_Wrapper|null|false null if the playlist has no VOD, false if the db is not valid
     */
    protected function open_vod_history_db($playlist_id, $provider)
    {
        hd_debug_print(null, true);

        if (!$this->is_vod_playlist($playlist_id) && (empty($provider) || !$provider->hasApiCommand(API_COMMAND_GET_VOD))) {
            hd_debug_print('Playlist does not support VOD');
            return null;
        }

        $vod_history_db = $this->get_history_path() . $this->make_base_name(VOD_HISTORY, $playlist_id, false) . ".db";
        $sql_vod_history = new Sql_Wrapper($vod_history_db);
        if (!$sql_vod_history->is_valid()) {
            $err = "Database $vod_history_db is not valid!";
            Dune_Last_Error::set_last_error(LAST_ERROR_PLAYLIST, $err);
            hd_debug_print($err);
            return false;
        }

        $query = sprintf(self::CREATE_VOD_HISTORY_TABLE, self::VOD_HISTORY_TABLE);
        $sql_vod_history->exec($query);
        hd_debug_print("VOD history db '$vod_history_db' inited!");
        return $sql_vod_history;
    }

    /**
     * Collect information about video and audio streams of the given url.
     *
     * bin/media_check.sh samples the stream for a few seconds instead of only probing it,
     * so beside the stream description ffmpeg reports how many bytes it moved for every
     * stream. That is the only way to get the bitrate of a live stream, the container
     * itself almost never declares one.
     *
     * @param string $stream_url
     * @param int|null $sample_duration how many seconds of the stream are read to measure the bitrate,
     *                                  null takes the PARAM_MEDIA_INFO_SAMPLE setting
     * @return array 'streams' - description of each detected stream, with its measured bitrate
     *               'info' - the video and audio streams as type, codec, lang, width, height, mapped, kbps
     *               'log' - ffmpeg messages, filled only when no stream was detected
     */
    protected function get_streams_info($stream_url, $sample_duration = null)
    {
        if ($sample_duration === null) {
            $sample_duration = $this->get_parameter(PARAM_MEDIA_INFO_SAMPLE, 5);
        }

        $descriptors = array(
            0 => array('pipe', 'r'), // stdin
            1 => array('pipe', 'w'), // sdout
            2 => array('pipe', 'w'), // stderr
        );

        hd_debug_print("Get media info for: $stream_url");
        $ffmpeg = get_ffmpeg_path();
        hd_debug_print("Using ffmpeg: $ffmpeg");
        /** @var array $pipes */
        $process = proc_open(
            // run with 'sh' as every plugin script; stderr is dropped by the shell, a pipe nobody reads could fill up
            // '-l info': its own log files, the background stream check ('-l check') may run at the same time
            sprintf('sh %s -l info -f %s -d %d %s 2>/dev/null',
                escapeshellarg(get_install_path('bin/media_check.sh')), escapeshellarg($ffmpeg), $sample_duration,
                escapeshellarg($stream_url)),
            $descriptors,
            $pipes);

        $out = array();
        if (is_resource($process)) {
            $output = stream_get_contents($pipes[1]);

            fclose($pipes[0]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);

            $out = self::parse_streams_info($output);
        }

        if (empty($out['streams'])) {
            $ffmpeg_log = get_temp_path('ffmpeg_info.log');
            if (file_exists($ffmpeg_log)) {
                $log = array();
                $content = str_replace("\r", PHP_EOL, file_get_contents($ffmpeg_log));
                foreach (explode(PHP_EOL, $content) as $line) {
                    if (preg_match('/\[.+]\s(.+)/', $line, $m)) {
                        $log[] = $m[1];
                    }
                }

                // verbose output is long and only the tail carries the reason of the failure
                if (count($log) > self::MEDIA_INFO_LOG_LINES) {
                    $log = array_slice($log, -self::MEDIA_INFO_LOG_LINES);
                }
                $out['log'] = $log;
            }
        }

        return $out;
    }

    /**
     * Start bin/media_check.sh in the background for the live or archive stream of the channel,
     * the result is taken by get_streams_check()
     *
     * @param string $channel_id
     * @param int $archive_ts -1 for live
     * @return bool
     */
    public function start_streams_check($channel_id, $archive_ts = -1)
    {
        $channel_row = $this->get_channel_info($channel_id, false);
        if (empty($channel_row)) {
            return false;
        }

        try {
            $stream_url = $this->generate_stream_url($channel_row, $archive_ts, true);
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
            return false;
        }

        $result_file = get_temp_path(self::STREAMS_CHECK_FILE);
        safe_unlink($result_file);

        // the script writes the result file only when ffmpeg is done.
        // a subshell with the rename after the script makes shell_exec wait for ffmpeg, the plain command does not
        $cmd = sprintf('sh %s -l check -f %s -d %d -o %s %s >/dev/null 2>&1 &',
            escapeshellarg(get_install_path('bin/media_check.sh')), escapeshellarg(get_ffmpeg_path()),
            $this->get_parameter(PARAM_MEDIA_INFO_SAMPLE, 5), escapeshellarg($result_file), escapeshellarg($stream_url));
        hd_debug_print("Start streams check: $cmd", true);
        shell_exec($cmd);

        return true;
    }

    /**
     * Result of the check started by start_streams_check()
     *
     * @return array|null null while the check is running, see parse_streams_info()
     */
    public function get_streams_check()
    {
        $result_file = get_temp_path(self::STREAMS_CHECK_FILE);
        if (!file_exists($result_file)) {
            return null;
        }

        $out = self::parse_streams_info(file_get_contents($result_file));
        safe_unlink($result_file);
        return $out;
    }

    /**
     * Parse the ffmpeg output collected by bin/media_check.sh
     *
     * @param string $output
     * @return array see get_streams_info()
     */
    protected static function parse_streams_info($output)
    {
        // the progress report is separated by CR, turn it into regular lines
        $output = str_replace("\r", "\n", $output);

        $streams = array();  // input stream index => description
        $types = array();    // input stream index => type, codec, lang, width, height
        $mapping = array();  // output stream index => input stream index
        $muxed = array();    // output stream index => bytes muxed
        $duration = 0.0;     // how many seconds of the stream were really read
        $in_header = true;   // everything before the 'Stream mapping' block describes the input

        foreach (explode("\n", $output) as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            if ($in_header) {
                if (strpos($line, 'Stream mapping') !== false || strpos($line, 'Output ') === 0) {
                    $in_header = false;
                } else if (preg_match('/^Stream #\d+:(\d+)\D/', $line, $m)) {
                    $streams[(int)$m[1]] = substr($line, 7);
                    // Stream #0:1[0x101](rus): Audio: aac (LC) ..., Stream #0:0[0x100]: Video: h264 (High) ..., 1920x1080 ...
                    if (preg_match('/^Stream #\d+:\d+[^:]*?(?:\((\w+)\))?: (Video|Audio): (\w+)/', $line, $t)) {
                        $type = array('type' => strtolower($t[2]), 'codec' => $t[3], 'lang' => $t[1]);
                        if ($type['type'] === 'video' && preg_match('/, (\d+)x(\d+)/', $line, $s)) {
                            $type['width'] = (int)$s[1];
                            $type['height'] = (int)$s[2];
                        }
                        $types[(int)$m[1]] = $type;
                    }
                }
                continue;
            }

            if (preg_match('/^Stream #\d+:(\d+) -> #\d+:(\d+)/', $line, $m)) {
                $mapping[(int)$m[2]] = (int)$m[1];
            } else if (preg_match('/Output stream #\d+:(\d+) \(\w+\): \d+ packets muxed \((\d+) bytes\)/', $line, $m)) {
                $muxed[(int)$m[1]] = (float)$m[2];
            } else if (preg_match('/\btime=(\d+):(\d+):(\d+(?:\.\d+)?)/', $line, $m)) {
                // the last progress report tells how much of the stream was processed
                $duration = $m[1] * 3600 + $m[2] * 60 + (float)$m[3];
            }
        }

        // bytes muxed are reported per output stream, report them per input stream
        $measured = array();
        foreach ($muxed as $out_idx => $bytes) {
            if (isset($mapping[$out_idx])) {
                $measured[$mapping[$out_idx]] = $bytes;
            }
        }

        $out = array();
        foreach ($streams as $idx => $description) {
            $description = preg_replace(
                '/ \(\[.*?\)| \(\w+ \/ 0x[0-9A-Fa-f]+\)| \[.*?]|, \d+ reference frames?|, [0-9k.]+ tb[rcnf]|, start [0-9.]+|, q=[0-9\-]+/',
                "", $description);
            if ($duration > 0 && isset($measured[$idx])) {
                $rate = sprintf(', ~%d kb/s', format_kbits($measured[$idx], $duration));
                // some streams declare a bitrate, the measured one is what really comes over the wire
                $replaced = preg_replace('/,\s*\d+\s*kb\/s/', $rate, $description, 1, $count);
                $description = $count ? $replaced : $description . $rate;
            }
            $out['streams'][] = $description;

            // the same as structured data, 'mapped' marks the streams ffmpeg selected like the player does
            if (isset($types[$idx])) {
                $type = $types[$idx];
                $type['mapped'] = in_array($idx, $mapping, true);
                $type['kbps'] = ($duration > 0 && isset($measured[$idx])) ? format_kbits($measured[$idx], $duration) : 0;
                $out['info'][] = $type;
            }
        }

        hd_debug_print("Detected streams: " . count($streams) . ", measured: " . count($measured)
            . ", sampled: $duration sec", true);

        return $out;
    }

    /**
     * @param array $items
     * @return array
     */
    protected static function check_epg_intervals($items)
    {
        $prev_end = 0;
        $fixed = array();
        foreach ($items as $start => $value) {
            $end = $value[PluginTvEpgProgram::end_tm_sec];
            // first entry
            if ($prev_end === 0) {
                $prev_end = $end;
                $fixed[$start] = $value;
                continue;
            }

            // found gap between programs.
            // fix start next program to previous end
            $start_fmt = format_datetime('Y-m-d H:i', $start);
            $end_prev_fmt = format_datetime('Y-m-d H:i', $prev_end);
            $end_fmt = format_datetime('Y-m-d H:i', $end);
            $name = $value[PluginTvEpgProgram::name];
            if ($start > $prev_end) {
                hd_debug_print("Gap interval: $name, $start ($start_fmt) - $end ($end_fmt)", true);
                hd_debug_print("Previous end at $prev_end ($end_prev_fmt)", true);
                $fixed[$prev_end] = $value;
            } else if ($start < $prev_end) {
                // found overlap. new program start before previous ending
                if ($end - $prev_end > 60) {
                    hd_debug_print("Overlapped interval: $name, $start ($start_fmt) - $end ($end_fmt)", true);
                    hd_debug_print("Previous end at $prev_end ($end_prev_fmt)", true);
                    // end of program is later than previous program ending
                    // shift start to previous end
                    $fixed[$prev_end] = $value;
                } else {
                    hd_debug_print("Inner interval: $name, $start ($start_fmt) - $end ($end_fmt)", true);
                    // This program fully inside previous. Just drop this program
                    continue;
                }
            } else {
                // all fine. Just store it
                $fixed[$prev_end] = $value;
            }
            $prev_end = $end;
        }

        return $fixed;
    }

    /**
     * @param array $channel_row
     * @param int $day_start_ts
     * @return array
     */
    protected function getFakeEpg($channel_row, $day_start_ts)
    {
        $day_epg = array();
        if ($this->get_bool_setting(PARAM_FAKE_EPG, false) && $channel_row[COLUMN_ARCHIVE] !== 0) {
            hd_debug_print('Create fake data for non existing EPG data');
            for ($start = $day_start_ts, $n = 1; $start <= $day_start_ts + 86400; $start += 3600, ++$n) {
                $day_epg[$start][PluginTvEpgProgram::end_tm_sec] = $start + 3600;
                $day_epg[$start][PluginTvEpgProgram::name] = TR::load('fake_epg_program') . " $n";
                $day_epg[$start][PluginTvEpgProgram::description] = '';
            }
        }

        return $day_epg;
    }
}
