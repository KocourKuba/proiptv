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

# Common actions
const ACTION_ADD_FAV = 'add_favorite';
const ACTION_ADD_MONEY_DLG = 'add_money_dlg';
const ACTION_ADD_PRESET = 'add_preset';
const ACTION_ADD_SELECTED_PRESET = 'add_selected_preset';
const ACTION_ADD_TO_EXTERNAL_SOURCE = 'add_external_source';
const ACTION_ADD_TO_LIST = 'add_to_list';
const ACTION_AUDIO = 'audio';
const ACTION_CALL_CLEAR_ALL_EPG = 'call_clear_all_epg'; // this action coded in manifest
const ACTION_CHANGE_BACKGROUND = 'change_background';
const ACTION_CHECK_EPG = 'check_epg';
const ACTION_CHECK_SELECTED_EPG = 'check_selected_epg';
const ACTION_CHOOSE_FILE = 'choose_file';
const ACTION_CHOOSE_FOLDER = 'choose_folder';
const ACTION_CLEAR_CACHE = 'clear_cache';
const ACTION_CONFIRM_CLEAR_DLG_APPLY = 'clear_apply_dlg';
const ACTION_CONFIRM_EXIT_DLG_APPLY = 'confirm_apply_dlg';
const ACTION_DISABLED = 'disabled';
const ACTION_DONATE_DLG = 'donate_dlg';
const ACTION_EDIT_CHANNEL_APPLY = 'apply_edit_channel';
const ACTION_EDIT_CHANNEL_DLG = 'edit_channel';
const ACTION_EDIT_JSON_SETTINGS_DLG = 'edit_json_settings';
const ACTION_EDIT_JSON_SETTINGS_DLG_APPLY = 'edit_json_settings_apply';
const ACTION_ADD_EPG_SERVER_DLG = 'add_epg_server_dlg';
const ACTION_ADD_EPG_SERVER_DLG_APPLY = 'add_epg_server_dlg_apply';
const ACTION_REMOVE_EPG_SERVER = 'remove_epg_server';
const ACTION_EDIT_PLAYLIST_SETTINGS = 'edit_playlist_settings';
const ACTION_EDIT_PROVIDER_DLG = 'select_provider';
const ACTION_EDIT_PROVIDER_DLG_APPLY = 'select_provider_apply';
const ACTION_EDIT_TITLE_APPLY = 'apply_edit_title';
const ACTION_EDIT_XMLTV_SETTINGS = 'edit_xmltv_settings';
const ACTION_EMPTY = 'empty';
const ACTION_EPG_CACHE_ENGINE = 'cache_engine';
const ACTION_EXPORT_APPLY_DLG = 'apply_export';
const ACTION_EXPORT_FOLDER_SELECTED = 'export_folder_selected';
const ACTION_FILE_SELECTED = 'file_selected';
const ACTION_FORCE_OPEN = 'force_open';
const ACTION_GROUP_PROTECT = 'group_protect';
const ACTION_GROUP_UNPROTECT = 'group_unprotect';
const ACTION_GROUP_UNPROTECT_PASS_APPLY = 'group_unprotect_pass_apply';
const ACTION_CHANNEL_PROTECT = 'channel_protect';
const ACTION_CHANNEL_UNPROTECT = 'channel_unprotect';
const ACTION_CHANNEL_UNPROTECT_PASS_APPLY = 'channel_unprotect_pass_apply';
const ACTION_IMPORT_FOLDER_SELECTED = 'import_folder_selected';
const ACTION_INDEX_EPG = 'index_epg';
const ACTION_INFO_DLG = 'info_dlg';
const ACTION_INVALIDATE = 'invalidate';
const ACTION_ITEM_ADD = 'item_add';
const ACTION_ITEM_BOTTOM = 'item_bottom';
const ACTION_ITEM_DELETE = 'item_delete';
const ACTION_ITEM_DELETE_BY_STRING = 'item_delete_custom';
const ACTION_ITEM_DELETE_CHANNELS = 'item_delete_channels';
const ACTION_ITEM_DOWN = 'item_down';
const ACTION_ITEM_PAGE_DOWN = 'item_page_down';
const ACTION_ITEM_PAGE_UP = 'item_page_up';
const ACTION_ITEM_REMOVE = 'item_remove';
const ACTION_ITEM_TOGGLE_MOVE = 'item_toggle_move';
const ACTION_ITEM_TOP = 'item_top';
const ACTION_ITEM_UP = 'item_up';
const ACTION_ITEMS_CLEAR = 'items_clear';
const ACTION_ITEMS_EDIT = 'items_edit';
const ACTION_ITEMS_SORT = 'items_sort';
const ACTION_JUMP_TO_CHANNEL = 'jump_to_channel';
const ACTION_JUMP_TO_CHANNEL_IN_GROUP = 'jump_to_channel_in_group';
const ACTION_MEDIA_INFO = 'media_info';
const ACTION_NEW_SEARCH = 'new_search';
const ACTION_OPEN_FOLDER = 'open_folder';
const ACTION_ORDER_SUPPORT = 'order_support';
const ACTION_PASSWORD_APPLY = 'password_apply';
const ACTION_PL_TYPE_DLG_APPLY = 'pl_type_dlg_apply';
const ACTION_PLAY_FOLDER = 'play_folder';
const ACTION_PLAY_ITEM = 'play_item';
const ACTION_PLUGIN_INFO = 'plugin_info';
const ACTION_PLUGIN_INFO_GITHUB = 'plugin_info_github';
const ACTION_PLUGIN_SETTINGS = 'plugin_settings';
const ACTION_QUALITY = 'quality';
const ACTION_REFRESH_SCREEN = 'refresh_screen';
const ACTION_RELOAD = 'reload';
const ACTION_RENAME_CHANNEL = 'rename_channel';
const ACTION_RENAME_GROUP = 'rename_group';
const ACTION_RESET_DEFAULT = 'reset_default';
const ACTION_RESET_ITEMS_SORT = 'reset_items_sort';
const ACTION_RESET_TYPE = 'reset_type';
const ACTION_RUN_FILTER = 'run_filter';
const ACTION_SEARCH = 'action_search';
const ACTION_SETUP_SCREEN = 'setup_screen';
const ACTION_SHORTCUT = 'shortcut';
const ACTION_SHOW_EPG_INFO = 'show_epg_info';
const ACTION_SHOW_SEARCH_DLG = 'create_search';
const ACTION_SLEEP_TIMER = 'sleep_timer';
const ACTION_SLEEP_TIMER_ADD = 'sleep_timer_add';
const ACTION_SLEEP_TIMER_CLEAR = 'sleep_timer_clear';
const ACTION_SORT = 'sort';
const ACTION_SORT_ALL = 'all';
const ACTION_SORT_CHANNELS = 'channels';
const ACTION_SORT_GROUPS = 'groups';
const ACTION_SORT_POPUP = 'sort_popup';
const ACTION_SORT_TYPE = 'sort_type';
const ACTION_URL_DLG_APPLY = 'url_dlg_apply';
const ACTION_WATCHED = 'watched';

const CONTROL_ACTION_EDIT = 'action_edit';
const CONTROL_ACTION_SOURCE = 'source';
const CONTROL_DETECT_ID = 'detect_id';
const CONTROL_EDIT_ITEM = 'edit_item';
const CONTROL_EDIT_NAME = 'set_item_name';
const CONTROL_EDIT_TYPE = 'playlist_type';
const CONTROL_PLAYLIST_IPTV = 'iptv';
const CONTROL_PLAYLIST_VOD = 'vod';
const CONTROL_URL_PATH = 'url_path';

# Special groups ID
const TV_ALL_CHANNELS_GROUP_ID = '##all_channels##';
const TV_ALL_CHANNELS_GROUP_CAPTION = 'plugin_all_channels';
const TV_ALL_CHANNELS_GROUP_ICON = 'plugin_file://icons/all_folder.png';

const TV_FAV_GROUP_ID = '##favorites##';
const TV_FAV_COMMON_GROUP_ID = '##common_favorites##';
const TV_FAV_GROUP_CAPTION = 'plugin_favorites';
const TV_FAV_GROUP_ICON = 'plugin_file://icons/favorite_folder.png';

const TV_HISTORY_GROUP_ID = '##playback_history_tv_group##';
const TV_HISTORY_GROUP_CAPTION = 'plugin_history';
const TV_HISTORY_GROUP_ICON = 'plugin_file://icons/history_folder.png';

const TV_CHANGED_CHANNELS_GROUP_ID = '##changed_channels_group##';
const TV_CHANGED_CHANNELS_GROUP_CAPTION = 'plugin_changed';
const TV_CHANGED_CHANNELS_GROUP_ICON = 'plugin_file://icons/changed_channels.png';

const VOD_GROUP_ID = '##mediateka##';
const VOD_GROUP_CAPTION = 'plugin_vod';
const VOD_GROUP_ICON = 'plugin_file://icons/vod_folder.png';

const VOD_FAV_GROUP_ID = '##movie_favorites##';
const VOD_FAV_GROUP_CAPTION = 'plugin_favorites';
const VOD_FAV_GROUP_ICON = 'plugin_file://icons/favorite_vod_folder.png';

const VOD_LIST_GROUP_ID = '##movie_list##';
const VOD_LIST_GROUP_CAPTION = 'movie_list';
const VOD_LIST_GROUP_ICON = 'plugin_file://icons/vod_list_folder.png';

const VOD_HISTORY_GROUP_ID = '##playback_history_vod_group##';
const VOD_HISTORY_GROUP_CAPTION = 'plugin_history';
const VOD_HISTORY_GROUP_ICON = 'plugin_file://icons/history_vod_folder.png';

const VOD_SEARCH_GROUP_ID = '##search_movie##';
const VOD_SEARCH_GROUP_CAPTION = 'search';
const VOD_SEARCH_GROUP_ICON = 'plugin_file://icons/search_movie_folder.png';

const VOD_FILTER_GROUP_ID = '##filter_movie##';
const VOD_FILTER_GROUP_CAPTION = 'filters';
const VOD_FILTER_GROUP_ICON = 'plugin_file://icons/filter_movie_folder.png';

const DEFAULT_GROUP_ICON = 'plugin_file://icons/default_group.png';
// icons of the firmware skin (r22 and newer)
const SKIN_SETUP_ICON = 'gui_skin://special_icons/top_section_setup.aai';
const SKIN_IMDB_ICON = 'gui_skin://special_icons/imdb.png';
const DEFAULT_CHANNEL_ICON_PATH = 'plugin_file://%proiptv%/icons/default_channel.png';
const DEFAULT_CHANNEL_ICON_PATH_SQ = 'plugin_file://%proiptv%/icons/default_channel_sq.png';

# Common parameters
const PLUGIN_ORDERS = 'orders';
const VOD_HISTORY = 'vod_history';
const VOD_SEARCH_LIST = 'vod_search';
const VOD_FILTER_LIST = 'vod_filter_items';
const TV_HISTORY = 'tv_history';
const IPTV_PLAYLIST = 'iptv_playlist';
const VOD_PLAYLIST = 'vod_playlist';

const COLUMN_ADULT = 'adult';
const COLUMN_ALIAS = 'alias';
const COLUMN_ARCHIVE = 'archive';
const COLUMN_ARCHIVE_TM = 'archive_tm';
const COLUMN_CACHE = 'cache';
const COLUMN_CATCHUP = 'catchup';
const COLUMN_CATCHUP_SOURCE = 'catchup_source';
const COLUMN_CH_NUMBER = 'ch_number';
const COLUMN_CHANGED = 'changed';
const COLUMN_CHANNEL_ID = 'channel_id';
const COLUMN_CUID = 'cuid';
const COLUMN_DESC = 'desc';
const COLUMN_DISABLED = 'disabled';
const COLUMN_DOMAIN = 'domain';
const COLUMN_DURATION = 'duration';
const COLUMN_ENABLED = 'enabled';
const COLUMN_END = 'end';
const COLUMN_EPG_ALIASES = 'epg_aliases';
const COLUMN_EPG_ID = 'epg_id';
const COLUMN_EPG_SHIFT = 'epg_shift';
const COLUMN_EXT_PARAMS = 'ext_params';
const COLUMN_EXTERNAL_PLAYER = 'external_player';
const COLUMN_GROUP_ID = 'group_id';
const COLUMN_GROUP_ORDER = 'group_order';
const COLUMN_HASH = 'hash';
const COLUMN_ICON = 'icon';
const COLUMN_ITEM = 'item';
const COLUMN_LAST_UPDATE = 'last_update';
const COLUMN_MOVIE_ID = 'movie_id';
const COLUMN_NAME = 'name';
const COLUMN_PARAM = 'param';
const COLUMN_PARENT_CODE = 'parent_code';
const COLUMN_PARSED_ID = 'parsed_id';
const COLUMN_PATH = 'path';
const COLUMN_PICON_HASH = 'picon_hash';
const COLUMN_PICON_URL = 'picon_url';
const COLUMN_PICONS_INFO = 'picons_info';
const COLUMN_PLAYLIST_ID = 'playlist_id';
const COLUMN_POSITION = 'position';
const COLUMN_PROGRAM_TITLE = 'program_title';
const COLUMN_SERIES_ID = 'series_id';
const COLUMN_SHORTCUT = 'shortcut';
const COLUMN_SHOW_TITLE = 'show_title';
const COLUMN_SPECIAL = 'special';
const COLUMN_START = 'start';
const COLUMN_TIME_END = 'time_end';
const COLUMN_TIME_START = 'time_start';
const COLUMN_TIMESHIFT = 'timeshift';
const COLUMN_TIMESTAMP = 'time_stamp';
const COLUMN_TITLE = 'title';
const COLUMN_TVG_NAME = 'tvg_name';
const COLUMN_TYPE = 'type';
const COLUMN_URI = 'uri';
const COLUMN_URL = 'url';
const COLUMN_VALUE = 'value';
const COLUMN_VIEW_PROGRESS = 'view_progress';
const COLUMN_WATCHED = 'watched';
const COLUMN_ZOOM = 'zoom';

// Screen params
const PARAM_ACTION = 'param_action';
const PARAM_ACTION_ID = 'action_id';
const PARAM_CANCEL_ACTION = 'cancel_action';
const PARAM_CAPTION = 'caption';
const PARAM_END_ACTION = 'end_action';
const PARAM_EXTENSION = 'extension';
const PARAM_FILEPATH = 'filepath';
const PARAM_FROM_TV = 'from_tv';
const PARAM_MANDATORY_PLAYBACK = 'mandatory_playback';
const PARAM_RECENT_FOLDER = 'recent_folder';
const PARAM_RECENT_IMAGE_FOLDER = 'last_image_folder';
const PARAM_SCREEN_ID = 'screen_id';
const PARAM_SELECTED_ACTION = 'selected_action';
const PARAM_SOURCE_WINDOW_ID = 'source_window_id';
const PARAM_WINDOW_COUNTER = 'window_counter';

// Screen view ids - keys of Dune_Default_UI_Parameters::$screens_views, looked up by
// get_screen_view(). An id that does not match a key there silently yields an empty view.
const VIEW_LIST_1X11_SMALL_INFO = 'list_1x11_small_info';
const VIEW_LIST_1X11_INFO = 'list_1x11_info';
const VIEW_LIST_2X11_SMALL_INFO = 'list_2x11_small_info';
const VIEW_LIST_3X11_NO_INFO = 'list_3x11_no_info';
const VIEW_LIST_1X10_VOD_INFO_NORMAL = 'list_1x10_vod_info_normal';
const VIEW_LIST_1X12_VOD_INFO_SMALL = 'list_1x12_vod_info_small';
const VIEW_ICONS_3X3_CAPTION = 'icons_3x3_caption';
const VIEW_ICONS_3X3_NO_CAPTION = 'icons_3x3_no_caption';
const VIEW_ICONS_4X3_CAPTION = 'icons_4x3_caption';
const VIEW_ICONS_4X3_NO_CAPTION = 'icons_4x3_no_caption';
const VIEW_ICONS_5X3_CAPTION = 'icons_5x3_caption';
const VIEW_ICONS_5X3_NO_CAPTION = 'icons_5x3_no_caption';
const VIEW_ICONS_5X4_CAPTION = 'icons_5x4_caption';
const VIEW_ICONS_5X4_NO_CAPTION = 'icons_5x4_no_caption';
const VIEW_ICONS_7X4_CAPTION = 'icons_7x4_caption';
const VIEW_ICONS_7X4_NO_CAPTION = 'icons_7x4_no_caption';
const VIEW_ICONS_5X2_MOVIE_CAPTION = 'icons_5x2_movie_caption';
const VIEW_ICONS_5X2_MOVIE_NO_CAPTION = 'icons_5x2_movie_no_caption';
const VIEW_ICONS_5X3_MOVIE_NO_CAPTION = 'icons_5x3_movie_no_caption';

// cookie params
const PARAM_COOKIE_ENABLE_DEBUG = 'enable_debug';
const PARAM_COOKIE_MEMORY_LIMIT = 'memory_limit';
const PARAM_COOKIE_ENABLE_NEWUI = 'enable_newui';
const PARAM_COOKIE_SHOW_VOD_LIBRARIES_ICON = 'show_vod_libraries_icon';
const PARAM_COOKIE_DISABLE_UPDATE = 'disable_update';

// plugin params
const PARAM_ADULT_PASSWORD = 'adult_password';
const PARAM_ASK_EXIT = 'ask_exit';
const PARAM_AUTO_PLAY = 'auto_play';
const PARAM_AUTO_RESUME = 'auto_resume';
const PARAM_CUR_PLAYLIST_ID = 'cur_playlist_id';
const PARAM_CURL_CONNECT_TIMEOUT = 'curl_connect_timeout';
const PARAM_CURL_DOWNLOAD_TIMEOUT = 'curl_download_timeout';
const PARAM_CURL_FILE_CACHE_TIME = 'curl_file_cache';
const PARAM_DAY_EPG = 'day_epg';
const PARAM_EPG_CACHE_PATH = 'xmltv_cache_path';
const PARAM_EPG_JSON_CACHE_PATH = 'json_cache_path';
const PARAM_EPG_FONT_SIZE = 'epg_font_size';
const PARAM_EPG_INFO_WINDOW = 'epg_info_window';
const PARAM_EPG_INFO_STREAM_CHECK = 'epg_info_stream_check';
const PARAM_FIX_PALETTE = 'fix_palette';
const PARAM_FULL_SIZE_REMOTE = 'use_full_size_remote';
const PARAM_GROUP_FONT_SIZE = 'group_font_size';
const PARAM_HISTORY_PATH = 'history_path';
const PARAM_ITEMS = 'items';
// folder of the last saved or restored settings backup, the restore lists its backups at once
const PARAM_LAST_BACKUP_FOLDER = 'last_backup_folder';
const PARAM_LAST_PLAYLIST = 'current_playlist';
const PARAM_LAST_TV_SEARCH = 'last_tv_search';
const PARAM_LAST_VOD_SEARCH = 'last_vod_search';
// search history of 'Search in media libraries' (json list), apart from the history of every media library
const PARAM_VOD_MERGED_SEARCH_LIST = 'vod_merged_search_list';
const PARAM_MEDIA_INFO_SAMPLE = 'media_info_sample';
const PARAM_PLAYLIST_FIRST = 'playlist_first';
const PARAM_SELECTED_FIRST = 'selected_first';
const PARAM_EPG_JSON_SERVERS = 'epg_json_servers';
const PARAM_SELECTED_XMLTV_FIRST = 'selected_xmltv_first';
const PARAM_SETTINGS_PASSWORD = 'settings_password';
const PARAM_SHOW_TV = 'show_tv';
const PARAM_SHOW_VOD_LIBRARIES_ICON = 'show_vod_libraries_icon';
const PARAM_TV_SHOW_ALL_LIBRARIES = 'tv_show_all_libraries';
const PARAM_VOD_LIBRARIES_VIEW = 'vod_libraries_view';
const PARAM_VOD_ROWS_MODE = 'vod_rows_mode';
const PARAM_VOD_SEARCH_LIBRARIES = 'vod_search_libraries';
const PARAM_SLEEP_TIMER_COUNTDOWN = 'sleep_timer_countdown';
const PARAM_SLEEP_TIMER_ENABLED = 'sleep_timer_enabled';
const PARAM_SLEEP_TIMER_POS = 'sleep_timer_pos';
const PARAM_SLEEP_TIMER_POWER = 'sleep_timer_power';
const PARAM_SLEEP_TIMER_STEP = 'sleep_timer_step';
const PARAM_SMB_SETUP = 'smb_setup';
const PARAM_SOURCE = 'source';

// playlist params
const PARAM_ARCHIVE_DELAY_TIME = 'archive_delay_time';
const PARAM_ARCHIVE_TM = 'archive_tm';
const PARAM_BUFFERING_TIME = 'buffering_time';
const PARAM_CACHE = 'cache';
const PARAM_CACHE_DIR = 'cache_dir';
const PARAM_CHANNEL_ID = 'channel_id';
const PARAM_CHANNEL_ROW = 'channel_row';
const PARAM_CHANNELS_DIRECT_URL = 'channels_direct_url';
const PARAM_CHANNELS_LIST = 'channels_list';
const PARAM_CHANNELS_LIST_NAME = 'channels_list_name';
const PARAM_CHANNELS_LIST_PATH = 'channels_list_path';
const PARAM_CHANNELS_ORDER = 'channels_order';
const PARAM_CHANNELS_SOURCE = 'channels_source';
const PARAM_CHANNELS_URL = 'channels_url';
const PARAM_CLEAR_PLAYLIST = 'clear_playlist';
const PARAM_CONF = 'config';
const PARAM_CUSTOM_DELETE_REGEX = 'custom_delete_regex';
const PARAM_CUSTOM_DELETE_STRING = 'custom_delete_string';
const PARAM_CUSTOM_FILE_PLAYLIST_IPTV = 'custom_playlist_iptv_file';
const PARAM_CUSTOM_PLAYLIST_IPTV = 'custom_playlist_iptv_url';
const PARAM_CUSTOM_PLAYLIST_VOD = 'custom_playlist_vod_url';
const PARAM_DEFAULT_CONFIG_PLAYLIST_ID = 'default';
const PARAM_DISABLED_CHANNELS = 'disabled_channels';
const PARAM_DISABLED_GROUPS = 'disabled_groups';
const PARAM_DUNE_FORCE_TS = 'dune_force_ts';
const PARAM_DUNE_PARAMS = 'dune_params';
const PARAM_EPG_CACHE_ENGINE = 'epg_cache_engine';
const PARAM_EPG_PLAYLIST = 'epg_playlist';
const PARAM_EPG_SHIFT_HOURS = 'epg_shift_hours';
const PARAM_EPG_SHIFT_MINS = 'epg_shift_mins';
const PARAM_EPG_SOURCE = 'epg_source';
const PARAM_EPISODE_ID = 'episode_id';
const PARAM_EXT_HTTP = 'ext_http';
const PARAM_EXT_VLC_OPTS = 'ext_vlc_opts';
const PARAM_EXT_XMLTV_SOURCES = 'xmltv_sources';
const PARAM_FAKE_EPG = 'fake_epg';
const PARAM_FAVORITES = 'favorites';
const PARAM_FILE = 'file';
const PARAM_GROUP_ID = 'group_id';
const PARAM_GROUPS_ICONS = 'groups_icons';
const PARAM_GROUPS_ORDER = 'groups_order';
const PARAM_HASH = 'hash';
const PARAM_HIDE_ALL_IN_PLAYER = 'hide_all_in_player';
const PARAM_ID_MAPPER = 'id_mapper';
const PARAM_INDEXING_FLAG = 'index_all';
const PARAM_INTERNAL_EPG_IDX = 'epg_idx';
const PARAM_IS_FAVORITE = 'is_favorite';
const PARAM_IS_FAVOURITES = 'is_favorites';
const PARAM_KNOWN_CHANNELS = 'known_channels';
const PARAM_LINK = 'link';
const PARAM_MOVIE_ID = 'movie_id';
const PARAM_NAME = 'name';
const PARAM_NETWORK_SHARE = 'network_share'; // json: network share of a file playlist, see smb_tree::make_network_share()
const PARAM_NEWUI_CHANNEL_POSITION = 'channel_position';
const PARAM_NEWUI_ICONS_IN_ROW = 'icons_in_row';
const PARAM_NEWUI_SEARCH_BY_GROUPS = 'search_by_groups';
const PARAM_NEWUI_SHOW_CHANNEL_CAPTION = 'show_channel_caption';
const PARAM_NEWUI_SHOW_CHANNEL_COUNT = 'show_channel_count';
const PARAM_NEWUI_SHOW_CONTINUES = 'show_continues';
const PARAM_NEWUI_SQUARE_ICONS = 'square_icons';
const PARAM_PARAMS = 'params';
const PARAM_PER_CHANNELS_ZOOM = 'per_channels_zoom';
const PARAM_PICONS_DELAY_LOAD = 'picons_delay_load';
const PARAM_PICONS_SOURCE = 'picons_source';
const PARAM_PLAYLIST_CACHE_TIME_IPTV = 'playlist_cache_time_iptv';
const PARAM_PLAYLIST_CACHE_TIME_VOD = 'playlist_cache_time_vod';
const PARAM_PLAYLIST_FOLDER = 'playlist_folder';
const PARAM_PLAYLIST_ID = 'playlist_id';
const PARAM_PLAYLIST_IPTV_ID = 'playlist_id';
const PARAM_PLAYLIST_STORAGE = 'playlist_storage';
const PARAM_PLAYLIST_TYPE = 'playlist_type';
const PARAM_PLAYLIST_VOD_ID = 'playlist_vod_id';
const PARAM_PLUGIN_BACKGROUND = 'plugin_background';
const PARAM_PROGRAM_TITLE = 'program_title';
const PARAM_PROVIDER = 'provider';
const PARAM_REFRESH_TOKEN = 'refresh_token';
const PARAM_RETURN_INDEX = 'return_index';
const PARAM_SELECTED_MIRROR = 'selected_mirror';
const PARAM_SELECTED_XMLTV_SOURCES = 'selected_xmltv_sources';
const PARAM_SERIES_ID = 'series_id';
const PARAM_SESSION_ID = 'session_id';
const PARAM_SHORTCUT = 'shortcut';
const PARAM_SHOW_ADULT = 'show_adult';
const PARAM_SHOW_ALL = 'show_all';
const PARAM_SHOW_CHANGED_CHANNELS = 'show_changed_channels';
const PARAM_SHOW_CLASSIC_CHANNEL_COUNT = 'show_classic_channel_count';
const PARAM_SHOW_EXT_EPG = 'show_ext_epg';
const PARAM_SHOW_FAVORITES = 'show_favorites';
const PARAM_SHOW_HISTORY = 'show_history';
const PARAM_SHOW_VOD = 'show_vod';
const PARAM_SQUARE_ICON = 'replace_playlist_icon';
const PARAM_STREAM_FORMAT = 'stream_format';
const PARAM_TOKEN = 'token';
const PARAM_TV_HISTORY_ITEMS = 'tv_history_items';
const PARAM_TYPE = 'type';
const PARAM_URI = 'uri';
const PARAM_USE_COMMON_FAV = 'use_common_fav';
const PARAM_USE_DUNE_PARAMS = 'use_dune_params';
const PARAM_USE_PICONS = 'use_picons'; // obsolete, converted to PARAM_PICONS_SOURCE
const PARAM_USE_VOD = 'use_vod';
const PARAM_USER_AGENT = 'user_agent';
const PARAM_CHANNELS_BUILD_STAMP = 'channels_build_stamp';
const PARAM_USER_CATCHUP = 'user_catchup';
const PARAM_USER_ID = 'user_id';
const PARAM_VALUE = 'value';
const PARAM_VIEW_PROGRESS = 'view_progress';
const PARAM_VOD_CATEGORY_MODE = 'vod_category_mode';
const PARAM_VOD_CATEGORIES_LAYOUT = 'vod_categories_layout';
const PARAM_VOD_IDX = 'vod_idx';
const PARAM_VOD_LAST = 'vod_last';
const PARAM_VOD_CATALOG_COMPACT = 'vod_catalog_compact';
const PARAM_VOD_NEWUI_FULL_INFO = 'vod_newui_full_info';
const PARAM_VOD_SAVE_RECENT = 'vod_save_recent';
const PARAM_VOD_TOPMENU_LIBRARIES = 'vod_topmenu_libraries';
const PARAM_VOD_SELECTED_AUDIO = 'audio';
const PARAM_VOD_SELECTED_QUALITY = 'quality';
const PARAM_XMLTV = 'xmltv_params';

const PARAM_GROUP_ORDINARY = 0;
const PARAM_GROUP_SPECIAL = 1;

const PARAM_DISABLED = 1;
const PARAM_ENABLED = 0;
const PARAM_ALL = -1;

const PARAM_NEW = 1;
const PARAM_REMOVED = -1;
const PARAM_CHANGED = 0;

const LIST_IDX = 'list_idx';
const IS_LIST_SELECTED = 'is_list_selected';
const PLAYLIST_PICONS = 'playlist_picons';
const XMLTV_PICONS = 'xmltv_picons';
const EPG_SERVER_PICONS = 'epg_server_picons';
const COMBINED_PICONS = 'combined_picons'; // obsolete, only for converting PARAM_USE_PICONS
const COMBINED_PICONS2 = 'combined_picons2'; // obsolete, only for converting PARAM_USE_PICONS

const XMLTV_SOURCE_PLAYLIST = 1;
const XMLTV_SOURCE_EXTERNAL = 2;
const XMLTV_SOURCE_ALL = 3;

const LAST_ERROR_PLAYLIST = 0;
const LAST_ERROR_VOD_LIST = 1;
const LAST_ERROR_REQUEST = 2;
const LAST_ERROR_XMLTV = 'xmltv_last_error';

const GROUPS_INFO = 'groups_info';
const GROUPS_ORDER = 'groups_order';
const CHANNELS_INFO = 'channels_info';

// Sql_Wrapper method names dispatched through the safe_sql_* wrappers
const SQL_EXEC = 'exec';
const SQL_EXEC_TRANSACTION = 'exec_transaction';
const SQL_QUERY_VALUE = 'query_value';
const SQL_FETCH_ARRAY = 'fetch_array';
const SQL_QUERY_CURSOR = 'query_cursor';
const SQL_BULK_INSERT = 'bulk_insert';
const SQL_PREPARE_BIND = 'prepare_bind';
const SQL_IS_TABLE_EXISTS = 'is_table_exists';
const SQL_IS_COLUMN_EXISTS = 'is_column_exists';
const SQL_IS_DATABASE_ATTACHED = 'is_database_attached';
const SQL_ATTACH_DATABASE = 'attachDatabase';
const SQL_DETACH_DATABASE = 'detachDatabase';

const INDEXING_DOWNLOAD = 1;
const INDEXING_CHANNELS = 2;
const INDEXING_ENTRIES = 4;
const INDEXING_ALL = 7; // INDEXING_DOWNLOAD | INDEXING_CHANNELS | INDEXING_ENTRIES

// macroses used to replace template in providers playlists
const MACRO_API = '{API}';
const MACRO_API_DOMAIN_ID = '{API_DOMAIN_ID}';
const MACRO_DEVICE_ID = '{DEVICE_ID}';
const MACRO_EPG_DOMAIN = '{EPG_DOMAIN}';
const MACRO_EXPIRE_DATA = '{EXPIRE_DATA}';
const MACRO_GUID = '{GUID}';
const MACRO_HASH_PASSWORD = '{HASH_PASSWORD}';
const MACRO_ID = '{ID}';
const MACRO_LOGIN = '{LOGIN}';
const MACRO_MIRROR = '{MIRROR}';
const MACRO_OTTKEY = '{OTTKEY}';
const MACRO_PASSWORD = '{PASSWORD}';
const MACRO_PL_DOMAIN_ID = '{DOMAIN_ID}';
const MACRO_PLAYLIST_IPTV = '{PLAYLIST}';
const MACRO_PLAYLIST_VOD = '{PLAYLIST_VOD}';
const MACRO_PROVIDER = '{PROVIDER}';
const MACRO_QUALITY_ID = '{QUALITY_ID}';
const MACRO_REFRESH_TOKEN = '{REFRESH_TOKEN}';
const MACRO_SERVER_ID = '{SERVER_ID}';
const MACRO_SESSION_ID = '{SESSION_ID}';
const MACRO_STREAM_ID = '{STREAM_ID}';
const MACRO_SUBDOMAIN = '{SUBDOMAIN}';
const MACRO_TOKEN = '{TOKEN}';
const MACRO_VOD_API = '{VOD_API}';
const MACRO_VPORTAL = '{VPORTAL}';

const MACRO_DAY = '{DAY}';
const MACRO_EPG_ID = '{EPG_ID}';
const MACRO_HOUR = '{HOUR}';
const MACRO_MIN = '{MIN}';
const MACRO_MONTH = '{MONTH}';
const MACRO_TIMESTAMP = '{TIMESTAMP}';
const MACRO_YEAR = '{YEAR}';

// provider type access
const PROVIDER_TYPE_PIN = 'pin';
const PROVIDER_TYPE_LOGIN = 'login';

const CURL_CACHE_SUBDIR = 'curl_cache';
const DIRECT_FILE_PLAYLIST_ID = 'custom_file';
const DIRECT_PLAYLIST_ID = 'custom';
const ENGINE_COMBINED = 'combined';
const ENGINE_JSON = 'json';
const ENGINE_XMLTV = 'xmltv';
const EPG_CACHE_SUBDIR_OLD = 'epg_cache';
const EPG_FAKE_EPG = 1;
const EPG_JSON_AUTH = 'json_auth';
const EPG_JSON_DISABLED = 'disabled';
const EPG_JSON_PARSER = 'parser';
const EPG_JSON_PRESET_ALIAS = 'alias';
const EPG_JSON_PRESET_ALIASES = 'aliases';
const EPG_JSON_PRESET_NAME = 'name';
const EPG_JSON_PRESET_ID = 'preset_id';
const EPG_JSON_PRESET_DOMAINS = 'api_domains';
const EPG_JSON_PRESET_DOMAIN = 'domain';
const EPG_JSON_PRESET_CACHE = 'cache';
const EPG_JSON_PRESET_PRIVATE = 'private';
const EPG_JSON_PRESETS = 'epg_presets';
const EPG_JSON_PRESETS_FILE = 'epg_presets.json';
const EPG_JSON_PRESETS_PLACEHOLDER = 'http://your.server';
const EPG_JSON_PRESETS_URL = 'presets_url';
const EPG_JSON_SERVER = 'epg_server';
const EPG_JSON_SOURCE = 'json_source';
const HISTORY_SUBDIR = 'history';
const JSON_EPG_CACHE_SUBDIR = 'json_epg_cache';
const XMLTV_CACHE_AUTO = 'auto';
const XMLTV_CACHE_MANUAL = 'manual';
const XMLTV_EPG_CACHE_SUBDIR = 'xmltv_epg_cache';
const EPG_CACHE_MAX_AGE_DAYS = 14;
// jpeg copies of webp posters for firmware older than r25 (www/cgi-bin/webp), removed when not requested for this long
const WEBP_CACHE_SUBDIR = 'webp_cache';
const WEBP_CACHE_MAX_AGE_DAYS = 14;

# Media types patterns
const AUDIO_PATTERN = 'mp3|ac3|wma|ogg|ogm|m4a|aif|iff|mid|mpa|ra|wav|flac|ape|vorbis|aac|a52';
const VIDEO_PATTERN = 'avi|mp4|mpg|mpeg|divx|m4v|3gp|asf|wmv|mkv|mov|ogv|vob|flv|ts|3g2|swf|ps|qt|m2ts';
const IMAGE_PREVIEW_PATTERN = 'png|jpg|jpeg|bmp|gif|aai';
const IMAGE_PATTERN = 'psd|pspimage|thm|tif|yuf|svg|ico|djpg|dbmp|dpng';
const BG_IMAGE_PATTERN = 'png|jpg|jpeg';
const PLAYLIST_PATTERN = 'm3u|m3u8';
const TEXT_FILE_PATTERN = 'txt|lst';
const EPG_PATTERN = 'xml|xmltv|gz';
const HTTP_PATTERN = '/^(https?):\/\/([^\?]+)\??/';
const TS_REPL_PATTERN = '/^(https?:\/\/)(.+)$/';
const PROVIDER_PATTERN = '/^([^@]+)@(.+)$/';
// 'name@link' line of an exported XMLTV sources list, the name may be an url itself
const NAMED_LINK_PATTERN = '/^([^@]+)@(https?:\/\/.+)$/i';
const VPORTAL_PATTERN = '/^portal::\[key:([^]]+)](.+)$/';

# Configuration parameters
const CONFIG_API_DOMAINS = 'api_domains';
const CONFIG_DEVICES = 'devices';
const CONFIG_EPG_ID_MAP = 'epg_id_map';
const CONFIG_HEADERS = 'headers';
const CONFIG_ICON_REPLACE = 'replace_icon_patterns';
const CONFIG_ID_MAP = 'id_map';
const CONFIG_ID_PARSER = 'id_parser';
const CONFIG_IGNORE_GROUPS = 'ignore_groups';
const CONFIG_PL_DOMAINS = 'domains';
const CONFIG_PLAYLIST_CATCHUP = 'playlist_catchup';
const CONFIG_PLAYLIST_MIRRORS = 'playlist_mirrors';
const CONFIG_PLAYLISTS_IPTV = 'playlists';
const CONFIG_PLAYLISTS_VOD = 'playlists_vod';
const CONFIG_QUALITIES = 'qualities';
const CONFIG_SERVERS = 'servers';
const CONFIG_STREAMS = 'streams';
const CONFIG_SUBDOMAIN = 'domain';
const CONFIG_URL_SUBST = 'url_subst';
const CONFIG_VOD_PARSER = 'vod_parser';
const CONFIG_XMLTV_SOURCES = 'xmltv_sources';

const API_COMMAND_ACCOUNT_INFO = 'account_info';
const API_COMMAND_ADD_PARAMS = 'add_params';
const API_COMMAND_GET_DEVICE = 'get_device';
const API_COMMAND_GET_PACKAGES = 'get_packages';
const API_COMMAND_GET_PLAYLIST = 'get_playlist';
const API_COMMAND_GET_SERVERS = 'get_servers';
const API_COMMAND_GET_VOD = 'get_vod';
const API_COMMAND_PAY = 'pay';
const API_COMMAND_REFRESH_TOKEN = 'refresh_token';
const API_COMMAND_REQUEST_TOKEN = 'request_token';
const API_COMMAND_SET_DEVICE = 'set_device';
const API_COMMAND_SET_SERVER = 'set_server';

const API_ACTION_MOVIE = 'movie';
const API_ACTION_SERIAL = 'serial';
const API_ACTION_FILTERS = 'filters';
const API_ACTION_SEARCH = 'search';
const API_ACTION_FILTER = 'filter';
