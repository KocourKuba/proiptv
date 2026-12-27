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

require_once 'lib/abstract_regular_screen.php';
require_once 'lib/user_input_handler_registry.php';
require_once 'starnet_vod_libraries_screen.php';
require_once 'starnet_vod_movie_screen.php';

/**
 * One search result for several media libraries. Every movie belongs to its own playlist:
 * the movie url carries its playlist id, the movie is played and remembered in the history of that playlist.
 */
class Starnet_Vod_Merged_Search_Screen extends Abstract_Regular_Screen
{
    const ID = 'vod_merged_search';

    // the search start asks the media libraries one by one on GUI_EVENT_TIMER, so the user input handler
    // never runs the whole search in one call and does not exceed the firmware operation time limit
    const ACTION_SEARCH_TICK = 'vod_merged_search_tick';
    // OK on an item of the list: the stub of a lost result starts the search again, a movie opens
    const ACTION_OPEN_ITEM = 'vod_merged_search_open';
    // media url parameter of the stub item shown instead of a lost result
    const PARAM_LOST = 'lost';
    // one media library per tick, the next one is asked after this 5 second pause, so the search
    // window can be cancelled before the next provider request
    const SEARCH_TICK_MS = 5000;

    // the collected first page of every media library is kept in the temp folder, so the merged result list
    // opens without asking the providers again and continues from them only when the user scrolls to the end.
    // A search is used only when it is marked complete. Started again within the time of the request cache (the
    // download settings, see get_search_cache_ttl()) from the end of the search, it opens this result at once,
    // later it is searched again. An open list keeps using its result whatever its age, so the search never runs
    // again by itself. The files are dropped SEARCH_CACHE_KEEP after the search when a new one starts and on reboot
    const SEARCH_CACHE_SUBDIR = 'vod_search';
    // the longest time of the request cache: no fresh search is older, an open list keeps its result this long
    const SEARCH_CACHE_KEEP = 86400;

    /**
     * Collected result of the current search:
     * 'key' - search string and playlists,
     * 'libraries' - playlist id => array('loaded' => bool, 'fetched' => bool, 'done' => bool,
     *                                   'name' => string, 'ids' => movie id => true),
     *              'loaded' - the library was initialized in this request,
     *              'fetched' - a page with no new movies ends the library (set after its first fetch in this
     *                          request, and from the start when nothing was collected for it),
     *              'done' - the library is not asked again,
     * 'movies' - array(playlist id, Short_Movie) in the order they are shown
     *
     * @var array|null
     */
    private static $search = null;

    ///////////////////////////////////////////////////////////////////////

    /**
     * @param string $search_string plain string or json encoded array with title and original_title
     * @param string[] $playlist_ids
     * @return false|string
     */
    public static function make_media_url_str($search_string, $playlist_ids)
    {
        return MediaURL::encode(array(
            PARAM_SCREEN_ID => static::ID,
            'search' => $search_string,
            'playlists' => implode(',', $playlist_ids),
        ));
    }

    /**
     * Starts the search in the media libraries with a progress dialog: the libraries are asked one by one by the
     * timer, then the merged result opens, or the movie itself if only one is found.
     * Nothing found is reported by a dialog instead of an empty list.
     * One media library is searched at once as before: its own search list opens with the first page,
     * pages the rest of the result in the movie list and needs no progress dialog
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string plain string or json encoded array with title and original_title
     * @param string[] $playlist_ids
     * @param array|null $back_action run by OK of the 'Nothing found' and error dialogs (the search history
     *                                comes back)
     * @return array
     */
    public static function make_search_action($plugin, $search_string, $playlist_ids, $back_action = null)
    {
        if (empty($playlist_ids)) {
            return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_no_vod_libraries'), $back_action);
        }

        if (count($playlist_ids) === 1) {
            // one library: its own search result with all its actions
            if (!$plugin->select_vod_playlist($playlist_ids[0])) {
                hd_debug_print('VOD not supported or disabled');
                return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_vod_not_available'), $back_action);
            }

            // as on entering the VOD: M3U VOD playlist is loaded to the search database, providers init their data
            if (!$plugin->vod->fetchVodCategories()) {
                hd_debug_print('Error: Fetch categories');
                return Action_Factory::show_title_dialog(TR::t('err_load_vod'),
                    Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST), $back_action);
            }

            return Starnet_Vod_Movie_List_Screen::make_search_action($plugin, $search_string,
                self::make_caption($search_string), $back_action);
        }

        hd_debug_print("Search in media libraries: " . implode(', ', $playlist_ids));

        // drop the stale collected searches before the new one is written: a cancelled search leaves its
        // file behind until it ages out
        self::cleanup_search_cache(dirname(self::make_search_cache_path($search_string, $playlist_ids)), '');

        // the same search collected before and still fresh: its result opens without asking the providers again
        if (self::load_search_cache($plugin, $search_string, $playlist_ids, true)) {
            hd_debug_print("Search result is taken from the cache: $search_string");
            return self::make_open_result_action($plugin, $search_string, $playlist_ids);
        }

        $state = self::make_search_state($plugin, $search_string, $playlist_ids);
        // the action goes through the params of the timer action as a string, like the found movie
        $back_str = is_null($back_action) ? '' : json_encode($back_action);
        $state['back'] = is_string($back_str) ? $back_str : '';
        return self::show_search_dialog($plugin, $state);
    }

    /**
     * State of the search start. It is carried in the params of the timer action, so it survives between the
     * ticks without touching the plugin parameters and is dropped together with the dialog
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return array
     */
    private static function make_search_state($plugin, $search_string, $playlist_ids)
    {
        // the names are resolved once: get_library_info() can ask the provider of the active playlist for a token,
        // so it must not run on every tick
        $names = array();
        foreach ($playlist_ids as $playlist_id) {
            $info = Starnet_Vod_Libraries_Screen::get_library_info($plugin, $playlist_id);
            $names[] = $info[PARAM_NAME];
        }

        $names_str = json_encode($names);
        return array(
            'search' => $search_string,
            'playlists' => implode(',', $playlist_ids),
            'names' => is_string($names_str) ? $names_str : '',
            'next' => 0,
            'failed' => 0,
            'count' => 0,
            'movie' => '',
        );
    }

    /**
     * Progress dialog of the search start. It is shown again after every tick with the new state, RETURN and
     * the cancel button close it and drop the search
     *
     * @param Default_Dune_Plugin $plugin
     * @param array $state
     * @return array
     */
    private static function show_search_dialog($plugin, $state)
    {
        $attrs = array(
            'timer' => Action_Factory::timer(self::SEARCH_TICK_MS),
            'actions' => array(
                GUI_EVENT_TIMER => User_Input_Handler_Registry::create_screen_action(static::ID,
                    self::ACTION_SEARCH_TICK, null, $state),
            ),
            // the window is not translucent: the movie list behind it made the text hard to read
            'dialog_params' => array('frame_style' => DIALOG_FRAME_STYLE_DEFAULT),
        );

        return Action_Factory::show_dialog(self::make_search_dialog_defs($plugin, $state), TR::t('vod_search_libraries'),
            Action_Factory::DEF_DLG_WIDTH, true, $attrs);
    }

    /**
     * Contents of the progress dialog: the query, the media libraries and the library being searched now
     *
     * @param Default_Dune_Plugin $plugin
     * @param array $state
     * @return array
     */
    private static function make_search_dialog_defs($plugin, $state)
    {
        $playlist_ids = explode(',', $state['playlists']);
        $total = count($playlist_ids);
        $current = min((int)$state['next'], $total - 1);

        $names = isset($state['names']) ? json_decode($state['names'], true) : null;
        if (!is_array($names) || count($names) !== $total) {
            // the names were not carried in the params: resolve them again
            $names = array();
            foreach ($playlist_ids as $playlist_id) {
                $info = Starnet_Vod_Libraries_Screen::get_library_info($plugin, $playlist_id);
                $names[] = $info[PARAM_NAME];
            }
        }

        $defs = array();
        Control_Factory::add_label($defs, TR::t('search'), self::make_query_caption($state['search']));
        Control_Factory::add_multiline_label($defs, TR::t('vod_libraries_selected'), implode(', ', $names), 8);
        Control_Factory::add_multiline_label($defs, TR::t('loading'),
            $names[$current] . ' (' . ($current + 1) . ' / ' . $total . ')');
        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return $defs;
    }

    /**
     * Search query as it was typed, without the caption prefix: the progress dialog has its own 'search' label
     *
     * @param string $search_string
     * @return string
     */
    private static function make_query_caption($search_string)
    {
        return implode(' / ', vod_standard::decode_search_keywords($search_string));
    }

    /**
     * @param string $search_string
     * @return string
     */
    private static function make_caption($search_string)
    {
        return TR::t('search__1', self::make_query_caption($search_string));
    }

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        $add_to_favorite = User_Input_Handler_Registry::create_action($this, ACTION_ADD_FAV, TR::t('add_to_favorite'));

        $actions[GUI_EVENT_KEY_ENTER] = User_Input_Handler_Registry::create_action($this, self::ACTION_OPEN_ITEM);
        $actions[GUI_EVENT_KEY_D_BLUE] = $add_to_favorite;
        $actions[GUI_EVENT_KEY_DUNE] = $add_to_favorite;

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        if ($user_input->control_id === self::ACTION_SEARCH_TICK) {
            return $this->search_tick($user_input);
        }

        if ($user_input->control_id === self::ACTION_OPEN_ITEM) {
            if (!isset($user_input->selected_media_url)) {
                return null;
            }

            $selected = MediaURL::decode($user_input->selected_media_url);
            if (!isset($selected->{self::PARAM_LOST})) {
                return Action_Factory::open_folder();
            }

            // the result is gone: the user asked for the search again, it runs with the progress dialog
            $parent = MediaURL::decode($user_input->parent_media_url);
            return self::make_search_action($this->plugin, safe_get_value($parent, 'search', ''),
                explode(',', safe_get_value($parent, 'playlists', '')));
        }

        if ($user_input->control_id !== ACTION_ADD_FAV || !isset($user_input->selected_media_url)) {
            return null;
        }

        // favorites of the movie playlist
        $media_url = MediaURL::decode($user_input->selected_media_url);
        if (!$this->plugin->select_vod_playlist(safe_get_value($media_url, PARAM_PLAYLIST_ID))) {
            return null;
        }

        $movie_id = $media_url->movie_id;
        $is_in_favorites = $this->plugin->is_channel_in_order(VOD_FAV_GROUP_ID, $movie_id);
        $this->plugin->change_vod_favorites($is_in_favorites ? PLUGIN_FAVORITES_OP_REMOVE : PLUGIN_FAVORITES_OP_ADD, $movie_id);

        return Action_Factory::invalidate_folders(
            array(
                $user_input->parent_media_url,
                Default_Dune_Plugin::get_group_media_url_str(VOD_FAV_GROUP_ID),
                Default_Dune_Plugin::get_group_media_url_str(VOD_HISTORY_GROUP_ID),
                Default_Dune_Plugin::get_group_media_url_str(VOD_GROUP_ID)
            )
        );
    }

    /**
     * One media library per timer tick: the dialog shows which library is asked, then the result opens.
     * The state comes back in the params of the action, the dialog keeps it until it is closed.
     * The dialog is closed and shown again with the new state instead of being re-armed by
     * change_behaviour/reset_controls: whether those actions apply to an open dialog is not documented
     *
     * @param object $user_input
     * @return array
     */
    protected function search_tick($user_input)
    {
        $search_string = (string)safe_get_value($user_input, 'search', '');
        $playlist_ids = explode(',', (string)safe_get_value($user_input, 'playlists', ''));
        $next = (int)safe_get_value($user_input, 'next', 0);
        $failed = (int)safe_get_value($user_input, 'failed', 0);
        $count = (int)safe_get_value($user_input, 'count', 0);
        $names = (string)safe_get_value($user_input, 'names', '');
        $movie = json_decode((string)safe_get_value($user_input, 'movie', ''), true);
        $back_str = (string)safe_get_value($user_input, 'back', '');
        $total = count($playlist_ids);

        if ($next < $total) {
            $playlist_id = $playlist_ids[$next];
            hd_debug_print("Search in media library $playlist_id (" . ($next + 1) . " of $total)");
            try {
                $movies = self::fetch_library_search_page($this->plugin, $playlist_id, $search_string);
            } catch (Exception $ex) {
                print_backtrace_exception($ex);
                $movies = null;
            }

            // keep the first page of the library for the merged result list: the list opens with this page
            // without asking the providers for it, the rest of the library is paged while the list is scrolled
            $library_names = json_decode($names, true);
            self::save_search_cache($search_string, $playlist_ids, $playlist_id,
                isset($library_names[$next]) ? $library_names[$next] : $playlist_id,
                is_array($movies) ? $movies : array(), $next === 0);

            if (is_null($movies)) {
                // clamp to the libraries processed so far: a repeated delivery of the same tick must not
                // count the same failure twice
                $failed = min($failed + 1, $next + 1);
            } else {
                // the count is carried in the tick params: a repeated delivery of the same tick counts the
                // same page again and keeps the same total, so only the ids repeated on the page are skipped
                $page_ids = array();
                foreach ($movies as $found_movie) {
                    $found_id = (string)$found_movie->id;
                    if ($found_id === '' || isset($page_ids[$found_id])) {
                        continue;
                    }

                    $page_ids[$found_id] = true;
                    ++$count;
                    // the only movie found so far: remember it in case it stays the only one
                    $movie = $count === 1
                        ? array(
                            'playlist' => $playlist_id,
                            'id' => $found_id,
                            'name' => $found_movie->name,
                            'poster' => $found_movie->poster_url,
                            'info' => $found_movie->info,
                        )
                        : null;
                }
            }

            ++$next;
        }

        if ($next >= $total) {
            $back_action = $back_str === '' ? null : json_decode($back_str, true);
            return self::finish_search($this->plugin, $search_string, $playlist_ids, $count, $movie, $failed,
                is_array($back_action) ? $back_action : null);
        }

        // json_encode() returns null on invalid UTF-8 of the provider strings: do not lose the movie this way
        $movie_str = is_array($movie) ? json_encode($movie) : '';
        $state = array(
            'search' => $search_string,
            'playlists' => implode(',', $playlist_ids),
            'names' => $names,
            'next' => $next,
            'failed' => $failed,
            'count' => $count,
            'movie' => is_string($movie_str) ? $movie_str : '',
            'back' => $back_str,
        );

        // the dialog is reopened rather than re-armed: closing the dialog and showing it again is the pattern
        // that does not depend on the firmware applying change_behaviour to an open dialog
        return Action_Factory::close_dialog_and_run(self::show_search_dialog($this->plugin, $state));
    }

    /**
     * All selected media libraries are asked: the merged result opens, or the only movie found. When nothing
     * is collected, the 'err_load_vod' dialog is shown if every library failed, the 'Nothing found' dialog
     * otherwise. In the rows view (the search is started from the catalog of the TV section) the result opens as
     * a catalog with a row per media library, see Starnet_Vod_Merged_Rows_Screen
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string
     * @param string[] $playlist_ids
     * @param int $count
     * @param array|null $movie
     * @param int $failed
     * @param array|null $back_action run by OK of the 'Nothing found' and error dialogs
     * @return array
     */
    private static function finish_search($plugin, $search_string, $playlist_ids, $count, $movie, $failed, $back_action = null)
    {
        $caption = self::make_caption($search_string);
        hd_debug_print("Search finished, movies found: $count, failed libraries: $failed");

        if ($failed < count($playlist_ids)) {
            // the error of a library that failed must not be shown later by a screen that reads it
            Dune_Last_Error::clear_last_error(LAST_ERROR_VOD_LIST);
        }

        if ($count === 0) {
            if ($failed >= count($playlist_ids)) {
                hd_debug_print("All media libraries failed to load");
                return Action_Factory::close_dialog_and_run(
                    Action_Factory::show_title_dialog(TR::t('err_load_vod'),
                        Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST), $back_action));
            }

            hd_debug_print("Nothing found: $search_string");
            return Action_Factory::close_dialog_and_run(
                Action_Factory::show_title_dialog($caption, TR::t('tv_screen_not_found'), $back_action));
        }

        if ($count === 1 && is_array($movie) && isset($movie['playlist'], $movie['id'])) {
            hd_debug_print("Only one movie found, open it: {$movie['id']} ({$movie['playlist']})");
            // the last searched library is selected now, the movie is opened in the context of its own one
            $plugin->select_vod_playlist($movie['playlist']);
            return Action_Factory::close_dialog_and_run(
                Starnet_Vod_Movie_List_Screen::make_open_found_movie_action($plugin,
                    new Short_Movie($movie['id'], $movie['name'], $movie['poster'], $movie['info'])));
        }

        // reached with two or more libraries, or with a single found movie whose fields could not be
        // carried in the params (json_encode failed): the cache already holds that page, so it opens
        self::complete_search_cache($search_string, $playlist_ids);

        return Action_Factory::close_dialog_and_run(self::make_open_result_action($plugin, $search_string, $playlist_ids));
    }

    /**
     * Opens the collected result: in the rows view a catalog with a row per media library, a list otherwise
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return array
     */
    private static function make_open_result_action($plugin, $search_string, $playlist_ids)
    {
        $media_url_str = $plugin->is_vod_rows_enabled()
            ? Starnet_Vod_Merged_Rows_Screen::make_media_url_str($search_string, $playlist_ids)
            : self::make_media_url_str($search_string, $playlist_ids);

        return Action_Factory::open_folder($media_url_str, self::make_caption($search_string));
    }

    /**
     * Life of a collected search from the end of the search: the time of the request cache from the download settings
     * (1 - 24 hours), so a search result is kept as long as the provider responses
     *
     * @param Default_Dune_Plugin $plugin
     * @return int seconds
     */
    private static function get_search_cache_ttl($plugin)
    {
        return max(1, (int)$plugin->get_parameter(PARAM_CURL_FILE_CACHE_TIME, 4)) * 3600;
    }

    /**
     * Collected result of the search by media library, in the order of the playlists: playlist id =>
     * array('name' => name of the media library, 'movies' => Short_Movie[]). The libraries without movies are left out.
     * Only the collected first pages: the rest of a library is paged by its own search list
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return array
     */
    public static function get_collected_libraries($plugin, $search_string, $playlist_ids)
    {
        // a lost result is looked for again: the search may have been run again since then
        if (is_null(self::$search) || self::is_lost_search() || self::$search['key'] !== self::make_key($search_string, $playlist_ids)) {
            if (!self::load_search_cache($plugin, $search_string, $playlist_ids, false)) {
                self::set_lost_search($search_string, $playlist_ids);
            }
        }

        $libraries = array();
        foreach ($playlist_ids as $playlist_id) {
            if (isset(self::$search['libraries'][$playlist_id])) {
                $libraries[$playlist_id] = array('name' => self::$search['libraries'][$playlist_id]['name'], 'movies' => array());
            }
        }

        foreach (self::$search['movies'] as $entry) {
            list($playlist_id, $movie) = $entry;
            if (isset($libraries[$playlist_id])) {
                $libraries[$playlist_id]['movies'][] = $movie;
            }
        }

        foreach ($libraries as $playlist_id => $library) {
            if (empty($library['movies'])) {
                unset($libraries[$playlist_id]);
            }
        }

        return $libraries;
    }

    /**
     * Caption of the search result
     *
     * @param string $search_string
     * @return string
     */
    public static function get_search_caption($search_string)
    {
        return self::make_caption($search_string);
    }

    /**
     * @inheritDoc
     */
    public function get_folder_range(MediaURL $media_url, $from_ndx, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print("from_ndx: $from_ndx, MediaURL: " . $media_url->get_media_url_string(true), true);

        $search_string = safe_get_value($media_url, 'search', '');
        $playlist_ids = explode(',', safe_get_value($media_url, 'playlists', ''));

        // the first page collected by the progress dialog: the result list opens with it without a provider
        // request. The provider is asked for that page again only to continue from it when the user scrolls,
        // and the collected ids filter the repeat. The list uses its result whatever its age
        // a lost result is looked for again: the search may have been run again since then
        if (is_null(self::$search) || self::is_lost_search() || self::$search['key'] !== self::make_key($search_string, $playlist_ids)) {
            if (!self::load_search_cache($this->plugin, $search_string, $playlist_ids, false)) {
                self::set_lost_search($search_string, $playlist_ids);
            }
        }

        if (self::is_lost_search()) {
            return $this->make_lost_search_range($from_ndx);
        }

        // next parts of the libraries
        while (count(self::$search['movies']) <= $from_ndx && !self::is_search_done()) {
            self::fetch_next($this->plugin, $search_string);
        }

        $total = count(self::$search['movies']);
        $fav_ids = array();
        $items = array();
        foreach (array_slice(self::$search['movies'], $from_ndx) as $entry) {
            /** @var Short_Movie $movie */
            list($playlist_id, $movie) = $entry;

            if (!isset($fav_ids[$playlist_id])) {
                $fav_ids[$playlist_id] = $this->plugin->select_vod_playlist($playlist_id)
                    ? array_flip($this->plugin->get_channels_order(VOD_FAV_GROUP_ID))
                    : array();
            }

            // the media library of the movie: the tags line of the info, else the last line of the info
            $library = self::$search['libraries'][$playlist_id]['name'];
            $info = empty($movie->info) ? $movie->name : $movie->info;
            $view_item_params = array(
                ViewItemParams::icon_path => $movie->poster_url,
                ViewItemParams::item_detailed_icon_path => empty($movie->big_poster_url) ? $movie->poster_url : $movie->big_poster_url,
                ViewItemParams::item_caption_color => DEF_LABEL_TEXT_COLOR_WHITE,
            );
            if (defined('ViewItemParams::item_detailed_info_tags')) {
                $view_item_params[ViewItemParams::item_detailed_info] = $info;
                $view_item_params[ViewItemParams::item_detailed_info_tags] = $library;
            } else {
                // a translation marker is translated by the firmware only as a whole string
                $view_item_params[ViewItemParams::item_detailed_info] = TR::translate($info) . "||$library";
            }

            $items[] = array(
                PluginRegularFolderItem::media_url => Starnet_Vod_Movie_Screen::make_vod_media_url_str(
                    $movie->id, $movie->name, $movie->poster_url, $movie->info, $playlist_id),
                PluginRegularFolderItem::caption => $movie->name,
                PluginRegularFolderItem::starred => isset($fav_ids[$playlist_id][$movie->id]),
                PluginRegularFolderItem::view_item_params => $view_item_params,
            );
        }

        return array(
            PluginRegularFolderRange::total => $total,
            PluginRegularFolderRange::more_items_available => !self::is_search_done(),
            PluginRegularFolderRange::from_ndx => min((int)$from_ndx, $total),
            PluginRegularFolderRange::count => count($items),
            PluginRegularFolderRange::items => $items
        );
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return string
     */
    private static function make_key($search_string, $playlist_ids)
    {
        return $search_string . "\n" . implode(',', $playlist_ids);
    }

    /**
     * The result of an open list whose collected search is gone (another search dropped it after a day, or the
     * file is broken): the list tells it, the search is not run again behind the user's back. OK in the list or
     * starting the search again shows the progress dialog
     *
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return void
     */
    private static function set_lost_search($search_string, $playlist_ids)
    {
        hd_debug_print("Media library search result is gone, the list is empty: $search_string");
        self::$search = array(
            'key' => self::make_key($search_string, $playlist_ids),
            'libraries' => array(),
            'movies' => array(),
            'lost' => true,
        );
    }

    /**
     * @return bool the result of the current search is gone, see set_lost_search()
     */
    public static function is_lost_search()
    {
        return !empty(self::$search['lost']);
    }

    /**
     * The list of a lost result: one item that tells it, OK on it starts the search again
     *
     * @param int $from_ndx
     * @return array
     */
    private function make_lost_search_range($from_ndx)
    {
        $items = array();
        if ((int)$from_ndx === 0) {
            $icon = get_image_path('search.png');
            $items[] = array(
                PluginRegularFolderItem::media_url => MediaURL::encode(array(self::PARAM_LOST => 1)),
                PluginRegularFolderItem::caption => TR::t('vod_search_result_lost'),
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::icon_path => $icon,
                    ViewItemParams::item_detailed_icon_path => $icon,
                    ViewItemParams::item_detailed_info => TR::t('vod_search_result_lost'),
                    ViewItemParams::item_caption_color => DEF_LABEL_TEXT_COLOR_WHITE,
                ),
            );
        }

        return array(
            PluginRegularFolderRange::total => 1,
            PluginRegularFolderRange::more_items_available => false,
            PluginRegularFolderRange::from_ndx => min((int)$from_ndx, 1),
            PluginRegularFolderRange::count => count($items),
            PluginRegularFolderRange::items => $items
        );
    }

    /**
     * One page of the search in one media library: the first page when $load is true, the next page of an
     * already initialized library otherwise. With $load the library is initialized as by entering its VOD:
     * M3U VOD playlist is loaded to the search database, providers init their data and the paging restarts
     * from page 1
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $playlist_id
     * @param string $search_string
     * @param bool $load initialize the library and restart its paging from page 1
     * @return Short_Movie[]|null null when the media library is not available
     */
    public static function fetch_library_search_page($plugin, $playlist_id, $search_string, $load = true)
    {
        if (empty($playlist_id) || !$plugin->select_vod_playlist($playlist_id)) {
            hd_debug_print("Media library of playlist $playlist_id is not available");
            return null;
        }

        if ($load) {
            if (!$plugin->vod->fetchVodCategories()) {
                hd_debug_print("Media library of playlist $playlist_id: fetch categories failed");
                return null;
            }

            $plugin->vod->reset_movie_counter();
            $plugin->vod->try_reset_pages();
            $plugin->vod->search_owner = self::make_search_owner($search_string);
        }

        return $plugin->vod->getSearchResults($search_string);
    }

    /**
     * @param string $search_string
     * @return string
     */
    private static function make_search_owner($search_string)
    {
        return 'merged:' . $search_string;
    }

    /**
     * Path of the cache file of the search. The first page of every media library is kept in the temp folder
     * (see SEARCH_CACHE_SUBDIR), so the result list shows it without asking the providers for that page;
     * the libraries keep paging from them when the user scrolls to the end of the list
     *
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return string
     */
    private static function make_search_cache_path($search_string, $playlist_ids)
    {
        return get_paved_path(get_temp_path(self::SEARCH_CACHE_SUBDIR), 0700)
            . '/' . md5(self::make_key($search_string, $playlist_ids)) . '.cache';
    }

    /**
     * @param string $path
     * @return array|null
     */
    private static function read_search_cache_file($path)
    {
        if (!file_exists($path)) {
            return null;
        }

        $data = @file_get_contents($path);
        if ($data === false || $data === '') {
            // an empty file cannot be a cache: drop it instead of keeping a broken entry
            @unlink($path);
            return null;
        }

        $cache = @unserialize($data);
        if (!is_array($cache)
            || !isset($cache['time'], $cache['libraries'], $cache['movies'])
            || !is_array($cache['libraries'])
            || !is_array($cache['movies'])) {
            hd_debug_print("Broken media library search cache: $path");
            return null;
        }

        return $cache;
    }

    /**
     * Writes the cache beside the real file and swaps it, so a reader of the merged list never sees a
     * half-written cache. The temporary file is removed when the swap fails
     *
     * @param string $path
     * @param array $cache
     * @return void
     */
    private static function write_search_cache_file($path, $cache)
    {
        // a unique temporary file per process: two writers of the same search must not splice each other
        $tmp_path = $path . '.' . getmypid() . '.tmp';
        $data = serialize($cache);
        if (@file_put_contents($tmp_path, $data) !== strlen($data)) {
            hd_debug_print("Can't write the media library search cache: $path");
            safe_unlink($tmp_path);
            return;
        }

        if (!move_file($tmp_path, $path)) {
            hd_debug_print("Can't replace the media library search cache: $path");
            safe_unlink($tmp_path);
        }
    }

    /**
     * Adds the movies found in one media library to the cache of the current search. A movie that is already
     * stored for this library is skipped, so a timer tick delivered twice cannot duplicate it
     *
     * @param string $search_string
     * @param string[] $playlist_ids
     * @param string $playlist_id
     * @param string $library_name
     * @param Short_Movie[] $movies
     * @param bool $reset
     * @return void
     */
    private static function save_search_cache($search_string, $playlist_ids, $playlist_id, $library_name, $movies, $reset)
    {
        $path = self::make_search_cache_path($search_string, $playlist_ids);
        $cache = $reset ? null : self::read_search_cache_file($path);
        if (!is_array($cache)) {
            $cache = array('libraries' => array(), 'movies' => array());
        }

        // the library is stored even when it gave nothing or failed: the result list needs its name
        $cache['libraries'][$playlist_id] = $library_name;

        // the ids collected for this library already
        $stored_ids = array();
        foreach ($cache['movies'] as $stored) {
            if (!is_array($stored) || !isset($stored['playlist'], $stored['id'])
                || !is_scalar($stored['playlist']) || !is_scalar($stored['id'])) {
                continue;
            }

            if ((string)$stored['playlist'] === (string)$playlist_id) {
                $stored_ids[$stored['id']] = true;
            }
        }

        foreach ($movies as $movie) {
            $id = (string)$movie->id;
            // a movie without id cannot be opened, and the file must hold exactly what the list loads
            if ($id === '' || isset($stored_ids[$id])) {
                continue;
            }

            $stored_ids[$id] = true;
            $cache['movies'][] = array(
                'playlist' => $playlist_id,
                'id' => $id,
                'name' => (string)$movie->name,
                'poster' => (string)$movie->poster_url,
                'big_poster' => (string)$movie->big_poster_url,
                'info' => (string)$movie->info,
            );
        }

        $cache['time'] = time();
        self::write_search_cache_file($path, $cache);

        if ($reset) {
            self::cleanup_search_cache(dirname($path), $path);
        }
    }

    /**
     * Marks the collected first page as complete: only then the result list uses it instead of asking the
     * providers for the first page
     *
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return void
     */
    private static function complete_search_cache($search_string, $playlist_ids)
    {
        $path = self::make_search_cache_path($search_string, $playlist_ids);
        $cache = self::read_search_cache_file($path);
        if (!is_array($cache)) {
            return;
        }

        $cache['complete'] = true;
        // the list loads exactly what the file holds: a movie the loader has to skip must not break the check
        $cache['count'] = count($cache['movies']);
        $cache['time'] = time();
        self::write_search_cache_file($path, $cache);
    }

    /**
     * Drops the collected searches older than SEARCH_CACHE_KEEP, so the temp folder does not grow
     *
     * @param string $dir
     * @param string $keep_path
     * @return void
     */
    private static function cleanup_search_cache($dir, $keep_path)
    {
        // the temporary files of an interrupted write are stale by the same rule
        $files = glob($dir . '/*.cache*');
        if (!is_array($files)) {
            return;
        }

        foreach ($files as $file) {
            if ($file !== $keep_path && time() - (int)@filemtime($file) > self::SEARCH_CACHE_KEEP) {
                safe_unlink($file);
            }
        }
    }

    /**
     * Restores the first page collected by the progress dialog. A missing, unfinished (not marked complete,
     * the number of movies does not match or a media library is missing) cache returns false, an expired one
     * only when $check_ttl is set (a new start of the search). Using the cache does not extend its life
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string
     * @param string[] $playlist_ids
     * @param bool $check_ttl the search is started again: an expired result is searched anew
     * @return bool
     */
    private static function load_search_cache($plugin, $search_string, $playlist_ids, $check_ttl)
    {
        $path = self::make_search_cache_path($search_string, $playlist_ids);
        $cache = self::read_search_cache_file($path);
        if (!is_array($cache)) {
            return false;
        }

        if (empty($cache['complete']) || !isset($cache['count'])) {
            hd_debug_print("Media library search cache is not complete: $path");
            return false;
        }

        // a new start of the search: the result expires the time of the request cache after the search
        // (complete_search_cache() is the last write of the file, reading it does not touch it). The file is kept:
        // the new search overwrites it, a list still open on it keeps working until then
        if ($check_ttl) {
            $mtime = @filemtime($path);
            if ($mtime === false || time() - $mtime > self::get_search_cache_ttl($plugin)) {
                hd_debug_print("Media library search cache is expired: $path");
                return false;
            }
        }

        // save_search_cache() stores a name for every library it ticks: a file that lacks one has lost
        // a whole media library and must not hide it from the result list
        $missing = array_diff($playlist_ids, array_map('strval', array_keys($cache['libraries'])));
        if (!empty($missing)) {
            hd_debug_print('Media library search cache lacks libraries: ' . implode(',', $missing));
            return false;
        }

        self::$search = array(
            'key' => self::make_key($search_string, $playlist_ids),
            'libraries' => array(),
            'movies' => array(),
        );

        foreach ($cache['libraries'] as $playlist_id => $name) {
            if (!is_scalar($name)) {
                continue;
            }

            // the collected page is only the beginning of the library result: the list continues from the
            // provider when the user scrolls to the end, so the library is not finished here
            self::$search['libraries'][$playlist_id] = array(
                'loaded' => false,
                'fetched' => false, // seeded from the collected ids after the movies are loaded
                'done' => false,
                'name' => $name,
                'ids' => array(),
            );
        }

        foreach ($cache['movies'] as $fields) {
            if (!is_array($fields)
                || !isset($fields['playlist'], $fields['id'], $fields['name'], $fields['poster'], $fields['info'])
                || !is_scalar($fields['playlist'])
                || !is_scalar($fields['id'])
                || $fields['id'] === '') {
                continue;
            }

            $playlist_id = (string)$fields['playlist'];
            if (!isset(self::$search['libraries'][$playlist_id])) {
                continue;
            }

            $movie = new Short_Movie($fields['id'], $fields['name'], $fields['poster'], $fields['info']);
            $movie->big_poster_url = isset($fields['big_poster']) ? $fields['big_poster'] : '';
            self::$search['libraries'][$playlist_id]['ids'][$movie->id] = true;
            self::$search['movies'][] = array($playlist_id, $movie);
        }

        foreach (self::$search['libraries'] as $playlist_id => &$library) {
            // a library with nothing collected starts its paging from page 1 in this request, so a page with
            // no new movies is the end of it. A library with a collected page gets that page again first and
            // must survive this repeat, so the next fetch advances to the page after it
            $library['fetched'] = empty($library['ids']);
        }
        unset($library);

        hd_debug_print('Media library search cache loaded, movies: ' . count(self::$search['movies']));

        // the cache was written by the ticks: the number of movies must match what the search finished with
        if (count(self::$search['movies']) !== (int)$cache['count']) {
            hd_debug_print('Media library search cache is incomplete, collected: '
                . count(self::$search['movies']) . ', expected: ' . $cache['count']);
            self::$search = null;
            return false;
        }

        return true;
    }

    /**
     * Next part of every library that is not finished yet. A library is finished when it gives no new movies:
     * the provider paging is over, or the whole result is returned again (M3U, providers without paging).
     * The page collected by the progress dialog repeats itself in a new request, its movies are filtered by ids
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string
     * @return void
     */
    private static function fetch_next($plugin, $search_string)
    {
        foreach (array_keys(self::$search['libraries']) as $playlist_id) {
            $library = &self::$search['libraries'][$playlist_id];
            if ($library['done']) continue;

            // the paging of a library is shared with its own screens: a search there restarted it. The search is
            // loaded again then, and the pages already shown here are skipped up to the first new movie
            $load = !$library['loaded'];
            $restarted = false;
            if (!$load && $plugin->select_vod_playlist($playlist_id)
                && $plugin->vod->search_owner !== self::make_search_owner($search_string)) {
                hd_debug_print("Media library of playlist $playlist_id: paging was restarted elsewhere, reload");
                $load = true;
                $restarted = true;
            }

            $count = 0;
            $pages = 0;
            do {
                $movies = self::fetch_library_search_page($plugin, $playlist_id, $search_string, $load);
                $load = false;
                if (is_null($movies)) {
                    break;
                }

                $library['loaded'] = true;
                foreach ($movies as $movie) {
                    // a movie without id cannot be opened: the collected page skips it as well
                    if ((string)$movie->id === '' || isset($library['ids'][$movie->id])) continue;

                    $library['ids'][$movie->id] = true;
                    self::$search['movies'][] = array($playlist_id, $movie);
                    ++$count;
                }
            } while ($restarted && $count === 0 && !empty($movies) && ++$pages < 20);

            if (is_null($movies)) {
                $library['done'] = true;
                continue;
            }

            hd_debug_print("Media library of playlist $playlist_id: found $count movies");
            // an empty page ends the library once its first page is behind it (see the 'fetched' flag):
            // the page collected by the dialog repeats in a new request and must not end it
            if ($count === 0 && $library['fetched']) {
                $library['done'] = true;
            }

            $library['fetched'] = true;
        }
        unset($library);
    }

    /**
     * @return bool
     */
    private static function is_search_done()
    {
        foreach (self::$search['libraries'] as $library) {
            if (!$library['done']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_ICONS_5X2_MOVIE_CAPTION,
        VIEW_ICONS_5X2_MOVIE_NO_CAPTION,
        VIEW_ICONS_5X3_MOVIE_NO_CAPTION,
        VIEW_LIST_1X12_VOD_INFO_SMALL,
        VIEW_LIST_1X10_VOD_INFO_NORMAL,
    );
}
