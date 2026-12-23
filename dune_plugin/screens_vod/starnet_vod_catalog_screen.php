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

require_once 'starnet_vod_movie_list_screen.php';

/**
 * The media library as a catalog (r25+, it opens from the media library epfs of the TV strip), it replaces the
 * category list on the same media url, see Default_Dune_Plugin::get_screen_by_url(). The list of the row titles on the
 * left is made by the firmware, every row is a category or a local group (favorites, history, play list) with
 * its first movies and the "show all" tile. Under the rows there is the info of the focused movie, as in the movie list.
 *
 * Only the first row is loaded with the screen (a row loaded later under the focus on the titles covers the rows
 * below it), the others are stubs that the firmware asks for by get_folder_rows() one by one. Traps are from the
 * catalog of Melange by Aidar Garikhanov.
 */
class Starnet_Vod_Catalog_Screen extends Starnet_Vod_Movie_List_Screen
{
    const ID = 'vod_catalog';

    const ACTION_OPEN_GROUP = 'catalog_open_group';
    const ACTION_GREEN_KEY = 'catalog_green_key';
    const ACTION_SHOW_ALL = 'catalog_show_all';
    const ACTION_CHANGE_VIEW = 'catalog_change_view';

    const ROW_TILES = 10;
    const ROW_STUBS = 9;
    const ROW_INACTIVE_HEIGHT = 300;
    const TITLE_ROW_HEIGHT = 55;
    // the compact view: the shell puts the title of the focused row ~25 px below the top of the rows (in the full view
    // right at it), the hints of the color keys at the bottom of the info go 20 px lower: ~5 px above the title in both
    const COMPACT_INFO_EXTRA = 20;
    const ITEMS_ROW_PREFIX = 'r';
    const TITLE_ROW_PREFIX = 't';
    const GROUP_PREFIX = 'g';
    const PARAMS_ID = 'vod_catalog';

    // tails of the item ids after <row id>:
    const ITEM_MORE = 'more';
    const ITEM_NOTE = 'note';
    const ITEM_STUB = 'stub';
    // a movie tile: <index>.<hash of the movie id>. The shell keeps the info of a tile by its id, a favorites or
    // history row that has changed gives its tiles new ids, see make_movie_item_tail()
    const ITEM_MOVIE_SEP = '.';

    // a local group can ask the provider for every movie it has not loaded yet: one call takes this many seconds,
    // the timer builds the view again and the row goes on, the loaded movies stay in the movie cache
    const LOCAL_GROUP_TIME_LIMIT = 3.0;
    const LOCAL_GROUP_TIMER_MS = 1000;
    const LOCAL_GROUP_MAX_TICKS = 30;

    // the geometry of the info and the art is inherited from the movie list, the catalog differs only by the mask of the art
    const ROWS_ART_MASK_URL = 'plugin_file://%shell_ext%/icons/mask.png';
    const MORE_ICON_URL = 'plugin_file://%shell_ext%/icons/more.png';

    /**
     * Rows of the shown media library: row id => id, title, list key or local group id, media url and caption of "show all"
     *
     * @var array
     */
    protected $catalog_rows = array();

    /**
     * Loaded movies: row id => Short_Movie[]
     *
     * @var array
     */
    protected $catalog_movies = array();

    /**
     * Media url of the media library of $catalog_movies
     *
     * @var string|null
     */
    protected $catalog_key;

    /**
     * Playlist of $catalog_rows and $catalog_movies. Every VOD context registers its own catalog screen under the same
     * id, so one instance serves the strip panes of all media libraries: their rows must not be answered from the
     * rows of another library (the local groups even have the same row ids)
     *
     * @var string|null
     */
    protected $catalog_playlist_id;

    /**
     * A local group was cut by the time limit
     *
     * @var bool
     */
    protected $local_group_cut = false;

    /**
     * Ticks of the timer since the catalog was opened
     *
     * @var int
     */
    protected $local_group_ticks = 0;

    /**
     * The next view is built by the timer
     *
     * @var bool
     */
    protected $is_timer_reload = false;

    /**
     * Local group of the row of the movie whose info is built
     *
     * @var string|null
     */
    protected $info_row_group;

    ///////////////////////////////////////////////////////////////////////

    /**
     * @return array
     */
    protected function do_get_action_map()
    {
        hd_debug_print(null, true);

        $actions[GUI_EVENT_KEY_ENTER] = User_Input_Handler_Registry::create_action($this, ACTION_OPEN_FOLDER);
        $actions[GUI_EVENT_KEY_PLAY] = User_Input_Handler_Registry::create_action($this, ACTION_PLAY_ITEM);
        $actions[GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE);
        $actions[GUI_EVENT_TIMER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER);
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);
        if ($this->is_search_supported()) {
            $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this, self::ACTION_OPEN_GROUP, TR::t('search'),
                array(LIST_IDX => VOD_SEARCH_GROUP_ID));
        }

        // adds the movie to the favorites or removes it, as on the TV rows screen: in the favorites row it always removes
        $add_to_favorite = User_Input_Handler_Registry::create_action($this, ACTION_ADD_FAV);
        $actions[GUI_EVENT_KEY_D_BLUE] = $add_to_favorite;
        $actions[GUI_EVENT_KEY_DUNE] = $add_to_favorite;

        $actions[GUI_EVENT_KEY_A_RED] = User_Input_Handler_Registry::create_action($this, self::ACTION_CHANGE_VIEW);

        // the key does not depend on the row in the action map, the handler looks at the selected row
        $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this, self::ACTION_GREEN_KEY);
        $actions[GUI_EVENT_KEY_CLEAR] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DELETE);

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $control_id = $user_input->control_id;

        // the catalog is the rows view only: the screens opened from it (a row, a movie) must use it too. A classic
        // entry (the media libraries screen, the search in several libraries) turns the mode off, and a catalog
        // saved in the epfs is shown again without open_epf_library() that turns it on
        if ($this->plugin->is_plugin_inited() && !$this->plugin->get_bool_parameter(PARAM_VOD_ROWS_MODE, false)) {
            $this->plugin->set_vod_rows_mode(true);
        }

        switch ($control_id) {
            case GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE:
                return $this->update_rows_info($user_input);

            case GUI_EVENT_TIMER:
                return $this->on_local_group_timer($user_input);

            case GUI_EVENT_KEY_POPUP_MENU:
                return $this->create_popup_menu($user_input);

            case self::ACTION_CHANGE_VIEW:
                $this->plugin->toggle_parameter(PARAM_VOD_CATALOG_COMPACT, false);
                if (Default_Dune_Plugin::get_vod_epf_playlist_id($user_input->parent_media_url) !== null
                    && Starnet_Epfs_Handler::switch_vod_epf_views($this)) {
                    // the catalog of the strip is the pane of its epfs file: an invalidation asks only its rows, the
                    // geometry of the view (the art) stays. The saved catalogs get the pane of the new view and the
                    // shell reads the epfs files again
                    return Action_Factory::reread_all_epfs(true);
                }
                return Action_Factory::invalidate_folders(array($user_input->parent_media_url));

            case self::ACTION_GREEN_KEY:
                // on a movie of the history row: delete it, as on the history screen. Otherwise the filter
                if (isset($user_input->selected_item_id) && $this->get_selected_row_group($user_input) === VOD_HISTORY_GROUP_ID) {
                    return $this->delete_selected_movie($user_input, $plugin_cookies);
                }

                return $this->is_filter_supported() ? self::make_open_filter_action() : null;

            case ACTION_ITEM_DELETE:
                return $this->delete_selected_movie($user_input, $plugin_cookies);

            case ACTION_CONFIRM_CLEAR_DLG_APPLY:
                $this->plugin->clear_all_vod_history();
                return $this->update_local_groups($user_input, $plugin_cookies);

            case ACTION_ADD_FAV:
            case ACTION_ADD_TO_LIST:
                // the parent changes the favorites or the play list of the selected movie
                $action = parent::handle_user_input($user_input, $plugin_cookies);
                return is_null($action) ? null : $this->update_local_groups($user_input, $plugin_cookies);

            case ACTION_OPEN_FOLDER:
                $action = $this->open_special_item($user_input);
                if ($action !== false) {
                    return $action;
                }
                break;

            case self::ACTION_OPEN_GROUP:
                return $this->open_group(safe_get_value($user_input, LIST_IDX));

            case self::ACTION_SHOW_ALL:
                return $this->open_row(safe_get_value($user_input, LIST_IDX));

            case Starnet_Vod_Category_List_Screen::ACTION_VOD_PLAYLIST_SELECTED:
                $provider = $this->plugin->vod->get_provider();
                if (is_null($provider) || !isset($user_input->{LIST_IDX})
                    || $user_input->{LIST_IDX} === $provider->GetPlaylistVodId()) {
                    return null;
                }

                hd_debug_print("select vod playlist: " . $user_input->{LIST_IDX});
                $provider->SetProviderParameter(PARAM_PLAYLIST_VOD_ID, $user_input->{LIST_IDX});
                return $this->reload_catalog($user_input, $plugin_cookies);

            case Starnet_Vod_Category_List_Screen::ACTION_VOD_CATEGORY_MODE_SELECTED:
                if (!isset($user_input->{LIST_IDX})
                    || $user_input->{LIST_IDX} === $this->plugin->vod->get_category_mode()) {
                    return null;
                }

                hd_debug_print("select vod category mode: " . $user_input->{LIST_IDX});
                $this->plugin->vod->set_category_mode($user_input->{LIST_IDX});
                $this->catalog_key = null;
                return $this->refresh_catalog($user_input, $plugin_cookies);

            case Starnet_Vod_Category_List_Screen::ACTION_EDIT_CATEGORIES:
                return Starnet_Vod_Categories_Screen::make_show_dialog_action(static::ID,
                    Starnet_Vod_Category_List_Screen::ACTION_CATEGORIES_CHANGED);

            case Starnet_Vod_Category_List_Screen::ACTION_CATEGORIES_CHANGED:
                // the rows are built again by the view, the catalog of the strip is saved again
                return $this->refresh_catalog($user_input, $plugin_cookies);

            case ACTION_RELOAD:
                return $this->reload_catalog($user_input, $plugin_cookies);
        }

        // actions with the selected movie, it is found by get_rows_movie()
        return parent::handle_user_input($user_input, $plugin_cookies);
    }

    /**
     * Local group of the selected row, on a tile or on the row titles on the left
     *
     * @param object $user_input
     * @return string|null null - a category
     */
    protected function get_selected_row_group($user_input)
    {
        if (isset($user_input->selected_item_id)) {
            list($row_id,) = self::parse_item_id($user_input->selected_item_id);
        } else if (isset($user_input->selected_row_id)) {
            // the items row or the title row of the group
            $row_id = (string)substr($user_input->selected_row_id, strlen(self::ITEMS_ROW_PREFIX));
        } else {
            return null;
        }

        $this->ensure_catalog_rows();
        return isset($this->catalog_rows[$row_id]) ? $this->catalog_rows[$row_id]['group'] : null;
    }

    /**
     * The history row: deletes the movie, on the row titles asks to clear the history. The favorites row: deletes the movie
     *
     * @param object $user_input
     * @return array|null
     */
    protected function delete_selected_movie($user_input, &$plugin_cookies)
    {
        $group = $this->get_selected_row_group($user_input);
        if (!isset($user_input->selected_item_id)) {
            return $group === VOD_HISTORY_GROUP_ID
                ? Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'), $this, ACTION_CONFIRM_CLEAR_DLG_APPLY)
                : null;
        }

        $movie = $this->get_rows_movie($user_input->selected_item_id);
        if (is_null($movie)) {
            return null;
        }

        if ($group === VOD_HISTORY_GROUP_ID) {
            hd_debug_print("Delete movie from history: $movie->id");
            $this->plugin->remove_vod_history($movie->id);
        } else if ($group === VOD_FAV_GROUP_ID) {
            $this->plugin->change_vod_favorites(PLUGIN_FAVORITES_OP_REMOVE, $movie->id);
        } else {
            return null;
        }

        return $this->update_local_groups($user_input, $plugin_cookies);
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    protected function update_local_groups($user_input, &$plugin_cookies)
    {
        return $this->make_local_rows_action($user_input->parent_media_url, $plugin_cookies);
    }

    /**
     * The favorites, the history or the play list of the selected media library have changed (on any screen or by the
     * end of a playback): the cached movies of the local rows are dropped. The catalog of the strip is the pane of its
     * epfs file: an invalidation asks only its stub rows again, all its rows are stubs (see
     * get_folder_view_v2()). Only a local row that appears or disappears changes the row list of the saved pane: the
     * catalog is saved as its epfs again and the shell reads the epfs files again. No info update follows the reading:
     * an update of the rows info after it crashed the shell (r25, SIGSEGV in strdup)
     *
     * @param string $folder_url the catalog: the epfs id of the strip catalog or the url of the catalog folder
     * @param object $plugin_cookies
     * @param string[] $other_urls other folders to invalidate
     * @param array|null $post_action runs after the update
     * @return array
     */
    public function make_local_rows_action($folder_url, &$plugin_cookies, $other_urls = array(), $post_action = null)
    {
        // done here, Default_Dune_Plugin::handle_user_input() does not do it again
        $this->plugin->vod_local_changed = false;

        // only the rows of the selected media library are cached, nothing is loaded here
        $this->drop_other_library();
        $cached = array();
        foreach ($this->catalog_rows as $row_id => $row) {
            if (!is_null($row['group'])) {
                unset($this->catalog_movies[$row_id]);
                $cached[] = $row['group'];
            }
        }

        $shown = $this->get_shown_local_groups();
        if (!empty($this->catalog_rows) && $cached !== $shown) {
            $this->catalog_rows = array();
            $this->catalog_key = null;
        }

        $urls = array_merge($other_urls, array(
            Default_Dune_Plugin::get_group_media_url_str(VOD_FAV_GROUP_ID),
            Default_Dune_Plugin::get_group_media_url_str(VOD_HISTORY_GROUP_ID),
            Default_Dune_Plugin::get_group_media_url_str(VOD_LIST_GROUP_ID),
            Default_Dune_Plugin::get_group_media_url_str(VOD_GROUP_ID)
        ));

        $playlist_id = Default_Dune_Plugin::get_vod_epf_playlist_id($folder_url);
        $saved = is_null($playlist_id) ? null : $this->get_saved_local_groups($folder_url);
        if (!is_null($saved) && $saved !== $shown) {
            hd_debug_print("the local rows of the saved catalog of $playlist_id have changed", true);
            if (Starnet_Epfs_Handler::store_vod_epf_catalog($playlist_id, $plugin_cookies)) {
                return Action_Factory::invalidate_folders($urls, Action_Factory::reread_all_epfs(true, $post_action));
            }
        }

        $urls[] = $folder_url;
        return Action_Factory::invalidate_folders($urls, $post_action);
    }

    /**
     * Local groups that have their row in the saved catalog of the strip, in the order of the rows
     *
     * @param string $epf_id
     * @return string[]|null null - no saved catalog (no file or the hint stub)
     */
    protected function get_saved_local_groups($epf_id)
    {
        $path = Starnet_Epfs_Handler::get_epfs_path($epf_id);
        if (!file_exists($path) || Starnet_Epfs_Handler::is_vod_epf_stub_file($path)) {
            return null;
        }

        $content = (string)@file_get_contents($path);
        $saved = array();
        foreach ($this->plugin->vod->get_special_groups() as $group) {
            if (empty($group)) continue;

            $group_id = $group[COLUMN_GROUP_ID];
            if (strpos($content, '"' . self::GROUP_PREFIX . substr(md5($group_id), 0, 8) . '"') !== false) {
                $saved[] = $group_id;
            }
        }

        // a catalog saved before all rows became stubs holds a row whole ("<row id>:f0"): an invalidation does not
        // ask it again, the catalog has to be saved again
        if (preg_match('/"[0-9a-f]{8}:[' . self::ITEM_ID_MODE_FULL . self::ITEM_ID_MODE_COMPACT . ']\d/', $content)) {
            $saved[] = 'whole';
        }

        return $saved;
    }

    /**
     * @return string[] ids of the local groups shown as rows, in the order of the rows
     */
    protected function get_shown_local_groups()
    {
        $shown = array();
        foreach ($this->plugin->vod->get_special_groups() as $group) {
            if (empty($group) || $group[ACTION_DISABLED]) continue;

            if ($this->is_local_group_shown($group[COLUMN_GROUP_ID])) {
                $shown[] = $group[COLUMN_GROUP_ID];
            }
        }
        return $shown;
    }

    /**
     * A local group cut by the time limit goes on: the view is built again, the focus stays. Without it the timer
     * waits for the local groups the firmware has not asked for yet, they can be cut too
     *
     * @param object $user_input
     * @return array|null
     */
    protected function on_local_group_timer($user_input)
    {
        if (!$this->is_local_group_timer_needed()) {
            return null;
        }

        $this->local_group_ticks++;
        if ($this->local_group_cut) {
            $this->is_timer_reload = true;
            return Action_Factory::invalidate_folders(array($user_input->parent_media_url));
        }

        return Action_Factory::change_behaviour($this->do_get_action_map(), self::LOCAL_GROUP_TIMER_MS);
    }

    /**
     * @return bool
     */
    protected function is_local_group_timer_needed()
    {
        if ($this->local_group_ticks >= self::LOCAL_GROUP_MAX_TICKS) {
            return false;
        }

        if ($this->local_group_cut) {
            return true;
        }

        foreach ($this->catalog_rows as $row_id => $row) {
            if (!is_null($row['group']) && !isset($this->catalog_movies[$row_id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * ENTER on a tile that is not a movie
     *
     * @param object $user_input
     * @return array|null|false false - it is a movie
     */
    protected function open_special_item($user_input)
    {
        // the focus is on the row titles or on a row without items
        if (!isset($user_input->selected_item_id)) {
            hd_debug_print('ENTER without a selected item, selected_header: ' . safe_get_value($user_input, 'selected_header'));
            return null;
        }

        list($row_id, $tail) = self::parse_item_id($user_input->selected_item_id);
        if ($tail === self::ITEM_MORE) {
            return $this->open_row($row_id);
        }

        if ($tail === self::ITEM_NOTE) {
            // the row is not loaded: the next view asks for it again
            return Action_Factory::invalidate_folders(array($user_input->parent_media_url));
        }

        return strncmp($tail, self::ITEM_STUB, strlen(self::ITEM_STUB)) === 0 ? null : false;
    }

    /**
     * "Show all" of the row: its tile and ENTER on its title on the left
     *
     * @param string|null $row_id
     * @return array|null
     */
    protected function open_row($row_id)
    {
        $this->ensure_catalog_rows();
        if (!isset($this->catalog_rows[$row_id])) {
            return null;
        }

        $row = $this->catalog_rows[$row_id];
        return Action_Factory::open_folder($row['url'], $row['title']);
    }

    /**
     * @param string|null $group_id
     * @return array|null
     */
    protected function open_group($group_id)
    {
        if ($group_id === VOD_SEARCH_GROUP_ID) {
            return Starnet_Vod_Search_Screen::make_show_history_action();
        }

        if ($group_id === VOD_FILTER_GROUP_ID) {
            return Starnet_Vod_Filter_Screen::make_show_history_action();
        }

        return null;
    }

    /**
     * VOD of the playlist is loaded again, it creates the VOD screens anew
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    protected function reload_catalog($user_input, &$plugin_cookies)
    {
        hd_debug_print('reload catalog');
        // the catalog of the strip: the url is the id of its epfs
        $playlist_id = Default_Dune_Plugin::get_vod_epf_playlist_id($user_input->parent_media_url);
        if (is_null($playlist_id)) {
            $playlist_id = safe_get_value(MediaURL::decode($user_input->parent_media_url), PARAM_PLAYLIST_ID);
        }
        if (empty($playlist_id) || $playlist_id === $this->plugin->get_active_playlist_id()) {
            $enabled = $this->plugin->init_vod_context(true);
        } else {
            $context = $this->plugin->get_vod_context($playlist_id, true);
            $enabled = !is_null($context) && $context->enabled;
        }

        if (!$enabled) {
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
        }

        return $this->refresh_catalog($user_input, $plugin_cookies);
    }

    /**
     * The categories of the catalog have changed (a reload, another VOD playlist or category mode of the provider).
     * The catalog of the strip is the pane of its epfs file: an invalidation asks only the rows of that pane, its
     * row list (the titles on the left) stays. So the catalog is saved as its epfs again and the shell reads the
     * epfs files again. A catalog that is not built (the provider did not answer) keeps its file, the folder
     * is only invalidated
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    protected function refresh_catalog($user_input, &$plugin_cookies)
    {
        $playlist_id = Default_Dune_Plugin::get_vod_epf_playlist_id($user_input->parent_media_url);
        if (!is_null($playlist_id) && Starnet_Epfs_Handler::store_vod_epf_catalog($playlist_id, $plugin_cookies)) {
            hd_debug_print("the saved catalog of $playlist_id is rebuilt", true);
            return Action_Factory::reread_all_epfs(true);
        }

        return Action_Factory::invalidate_folders(array($user_input->parent_media_url));
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function create_popup_menu($user_input)
    {
        $row_group = $this->get_selected_row_group($user_input);
        $is_tile = isset($user_input->selected_item_id);
        $movie = $is_tile ? $this->get_rows_movie($user_input->selected_item_id) : null;
        // on a tile of the history the green key deletes the movie (see ACTION_GREEN_KEY), not the filter
        $on_history_tile = !is_null($movie) && $row_group === VOD_HISTORY_GROUP_ID;

        // the other actions first
        $other_items = array();
        if (!is_null($movie) && $this->is_list_supported()) {
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_TO_LIST, TR::t('add_to_list'));
        } else if (!$is_tile && $row_group === VOD_HISTORY_GROUP_ID) {
            // on the row titles on the left
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_DELETE, TR::t('clear_history'), 'brush.png');
        }
        $other_items[] = Control_Factory::menu_separator();

        Starnet_Vod_Category_List_Screen::add_source_menu_items($other_items, $this->plugin, $this);

        if ($on_history_tile && $this->is_filter_supported()) {
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                self::ACTION_OPEN_FILTER, TR::t(VOD_FILTER_GROUP_CAPTION), 'filter.png');
        }

        if ($this->is_search_supported()) {
            $this->add_search_all_libraries_item($other_items);
        }

        // the catalog of the strip is reloaded from the popup menu of its item in the strip (see
        // Starnet_Entry_Handler::get_topmenu_popup_action()), the catalog opened as a folder keeps the item
        $url_str = (string)safe_get_value($user_input, 'parent_media_url', '');
        if (is_null(Default_Dune_Plugin::get_vod_epf_playlist_id($url_str))) {
            $other_items[] = Control_Factory::menu_separator();
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_RELOAD,
                TR::t('playlist_vod_reload'), 'refresh.png');
        }

        // then the colour keys in the key order, with their icons: the view (tiles only, the row titles on the left
        // have no selected item), delete in the history or the filter, the search, the favorites of the movie
        $key_items = array();
        if ($is_tile) {
            $key_items[] = $this->make_view_menu_item();
        }

        if ($on_history_tile) {
            $key_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_DELETE, TR::t('delete'),
                PaneParams::fav_button_green);
        } else if ($this->is_filter_supported()) {
            $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
                self::ACTION_OPEN_FILTER, TR::t(VOD_FILTER_GROUP_CAPTION), PaneParams::fav_button_green);
        }

        if ($this->is_search_supported()) {
            $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
                self::ACTION_OPEN_GROUP, TR::t(VOD_SEARCH_GROUP_CAPTION), PaneParams::fav_button_yellow,
                array(LIST_IDX => VOD_SEARCH_GROUP_ID));
        }

        if (!is_null($movie) && $this->is_favorite_toggle_allowed($movie)) {
            $key_items[] = $this->make_favorite_menu_item($movie->id);
        }

        $menu_items = Control_Factory::compose_popup_menu($other_items, $key_items);
        return empty($menu_items) ? null : Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * The rows start with the title of a row: in the compact view it is lower, see COMPACT_INFO_EXTRA
     *
     * @inheritDoc
     */
    protected function get_rows_info_extra($compact = null)
    {
        return $this->is_compact_view($compact) ? self::COMPACT_INFO_EXTRA : 0;
    }

    /**
     * The catalog restores its rows itself, see ensure_catalog_rows()
     *
     * @inheritDoc
     */
    protected function make_lost_rows_reload($user_input)
    {
        return null;
    }

    /**
     * "Search in all media libraries" after the search of this library: the search of 'Медиатеки ProIPTV' (the
     * standard search dialog, the media libraries selected in the show settings, one list of the found movies).
     * Only when more than one library is selected (they all are in the "Media libraries" top menu item), the search
     * of this one is the item above
     *
     * @param array $menu_items
     * @return void
     */
    protected function add_search_all_libraries_item(&$menu_items)
    {
        $shown = 0;
        foreach ($this->plugin->get_vod_libraries_view_config() as $is_shown) {
            if ($is_shown) {
                $shown++;
            }
        }
        if ($shown < 2) {
            return;
        }

        $action = User_Input_Handler_Registry::create_screen_action(Starnet_Vod_Libraries_Screen::ID,
            ACTION_SHOW_SEARCH_DLG, TR::t('vod_search_all_libraries'), array(PARAM_FROM_TV => 1));
        if (!is_null($action)) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($action, TR::t('vod_search_all_libraries'), 'search.png');
        }
    }

    ///////////////////////////////////////////////////////////////////////
    // Rows and their data

    /**
     * @inheritDoc
     */
    public function get_folder_view_v2(MediaURL $media_url, $sel_state, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $this->rows_last_viewed = null;
        $this->drop_other_library();
        $key = $media_url->get_raw_string();
        if ($this->catalog_key !== $key) {
            $this->catalog_key = $key;
            $this->catalog_movies = array();
        }

        if (!$this->is_timer_reload) {
            $this->local_group_ticks = 0;
        }
        $this->is_timer_reload = false;
        $this->local_group_cut = false;

        $this->build_catalog_rows();

        // the local groups change while the catalog is under another screen, the categories are kept until a reload
        foreach ($this->catalog_rows as $row_id => $row) {
            if (!is_null($row['group'])) {
                unset($this->catalog_movies[$row_id]);
            }
        }

        $rows = array(Rows_Factory::vgap_row(10, 10));
        $is_first = true;
        foreach ($this->catalog_rows as $row_id => $row) {
            $rows[] = Rows_Factory::title_row(self::TITLE_ROW_PREFIX . $row_id, $row['title'], self::GROUP_PREFIX . $row_id,
                null, null, TitleRowsParams::width, self::TITLE_ROW_HEIGHT, 30, 100, 9);

            // every row is a stub, the shell asks for it: the saved catalog of the strip keeps a whole row as it was
            // saved, an invalidation asks only the stubs again (see make_local_rows_action()). So the favorites,
            // the history and the favorite stars of the categories are up to date after an invalidation
            $rows[] = $this->make_stub_row($row_id);
            $is_first = false;
        }

        if ($is_first) {
            // the message stands in the middle of the screen, its size is the same as the firmware hints use
            $rows[] = Rows_Factory::gcomps_row('empty',
                array(GComps_Factory::label_v2(GComp_Geom::place_center(), null,
                    TR::load('tv_screen_not_found'), 1, '#808080FF', 48)),
                '', 1920, 820);
        }
        $rows[] = Rows_Factory::vgap_row(80, 80);

        return array(
            PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
            PluginFolderView::multiple_views_supported => false,
            PluginFolderView::folder_type => null,
            PluginFolderView::archive => null,
            PluginFolderView::data => array(
                PluginRowsFolderView::pane => $this->get_catalog_pane($rows, $is_first),
                PluginRowsFolderView::actions => $this->get_action_map($media_url, $plugin_cookies),
                PluginRowsFolderView::timer => $this->is_local_group_timer_needed() ? Action_Factory::timer(self::LOCAL_GROUP_TIMER_MS) : null,
                PluginRowsFolderView::sel_state => $sel_state,
            )
        );
    }

    /**
     * One row a call, the firmware asks for the others next. Always a row with the asked id: after a reply
     * without rows the firmware asks again at once (every ~1 ms, seen by the author of Melange)
     *
     * @inheritDoc
     */
    public function get_folder_rows(MediaURL $media_url, $row_ids)
    {
        hd_debug_print(null, true);

        $this->rows_last_viewed = null;
        $id = isset($row_ids[0]) ? (string)$row_ids[0] : '';
        $this->ensure_catalog_rows();

        $row_id = (string)substr($id, strlen(self::ITEMS_ROW_PREFIX));
        if (isset($this->catalog_rows[$row_id])) {
            $row = $this->make_catalog_row($row_id,
                array_flip($this->plugin->get_channels_order(VOD_FAV_GROUP_ID)), $this->get_list_ids());
        } else {
            // a row of a saved pane that the provider does not have anymore
            hd_debug_print("Unknown row: $id");
            $row = $this->make_failed_row($id);
        }

        return array(PluginFolderRows::rows => array($row));
    }

    /**
     * The reply for the lazy rows of a saved pane whose media library can not be selected (a removed playlist,
     * a VOD that is not available): the failed row, not the rows of the library selected before
     *
     * @param array $row_ids
     * @return array
     */
    public function get_failed_folder_rows($row_ids)
    {
        $id = isset($row_ids[0]) ? (string)$row_ids[0] : '';
        hd_debug_print("Media library is not available, failed row: $id");
        return array(PluginFolderRows::rows => array($this->make_failed_row($id)));
    }

    /**
     * The failed row keeps the ids of the stub it replaces: the group of its title row on the left and the item ids
     * of the row. A row in an unknown group crashes the shell (SIGSEGV in string_set_remove)
     *
     * @param string $id
     * @return array
     */
    protected function make_failed_row($id)
    {
        $row_id = (string)substr($id, strlen(self::ITEMS_ROW_PREFIX));
        return $this->make_row_from_items($id, '', self::GROUP_PREFIX . $row_id,
            array(Rows_Factory::add_regular_item($this->make_item_id($row_id, self::ITEM_NOTE), self::ROWS_FAILED_URL, TR::load('vod_catalog_row_failed'))));
    }

    /**
     * Rows of the media library: the local groups and the categories, the sub categories instead of their parent
     *
     * @return void
     */
    protected function build_catalog_rows()
    {
        $this->catalog_rows = array();
        $this->catalog_playlist_id = Vod_Context::$selected_playlist_id;

        $titles = array();
        foreach ($this->plugin->vod->get_special_groups() as $group) {
            if (!empty($group)) {
                $titles[$group[COLUMN_GROUP_ID]] = $group[COLUMN_TITLE];
            }
        }

        foreach ($this->get_shown_local_groups() as $group_id) {
            $this->add_catalog_row($group_id, TR::load($titles[$group_id]), null, $group_id,
                Default_Dune_Plugin::get_group_media_url_str($group_id));
        }

        if (!$this->plugin->vod->fetchVodCategories()) {
            hd_debug_print('Error: Fetch categories');
            return;
        }

        // the categories as the user arranged them, see Starnet_Vod_Categories_Screen
        $category_index = $this->plugin->vod->get_shown_category_index();
        foreach ($category_index as $category) {
            $sub_categories = $category->get_sub_categories();
            foreach (is_null($sub_categories) ? array($category) : $sub_categories as $leaf) {
                $category_id = $leaf->get_id();
                // these are not lists of movies
                if ($category_id === Vod_Category::FLAG_SEARCH || $category_id === Vod_Category::FLAG_FILTER) continue;

                $url = Starnet_Vod_Category_List_Screen::make_movies_media_url_str($leaf);
                $this->add_catalog_row($url, $leaf->get_caption(), self::get_list_key(MediaURL::decode($url)), null, $url);
            }
        }

        hd_debug_print('Catalog rows: ' . count($this->catalog_rows));
    }

    /**
     * @param string $key unique in the catalog, the row id does not depend on the place of the row
     * @param string $title
     * @param string|null $list_key
     * @param string|null $group local group id
     * @param string $url media url of "show all"
     * @return void
     */
    protected function add_catalog_row($key, $title, $list_key, $group, $url)
    {
        $this->catalog_rows[substr(md5($key), 0, 8)] = array('title' => $title, 'list_key' => $list_key, 'group' => $group, 'url' => $url);
    }

    /**
     * @param string $group_id
     * @return bool
     */
    protected function is_local_group_shown($group_id)
    {
        switch ($group_id) {
            case VOD_FAV_GROUP_ID:
                return $this->plugin->get_order_count(VOD_FAV_GROUP_ID) > 0;

            case VOD_HISTORY_GROUP_ID:
                return $this->plugin->get_all_vod_history_count() !== 0;

            case VOD_LIST_GROUP_ID:
                $provider = $this->plugin->vod->get_provider();
                return !empty($provider) && Default_Dune_Plugin::is_provider_m3u_vod($provider)
                    && $this->plugin->get_order_count(VOD_LIST_GROUP_ID) > 0;
        }

        // the search and the filter are not rows, they are in the popup menu
        return false;
    }

    /**
     * A fresh php process has no rows, also a screen can be asked without its view. The rows and the movies of
     * another media library are dropped: the strip shows the panes of all libraries by this one screen, see
     * $catalog_playlist_id
     *
     * @return void
     */
    protected function ensure_catalog_rows()
    {
        $this->drop_other_library();
        if (empty($this->catalog_rows)) {
            $this->build_catalog_rows();
        }
    }

    /**
     * The rows and the movies of another media library are dropped, see $catalog_playlist_id
     *
     * @return void
     */
    protected function drop_other_library()
    {
        if ($this->catalog_playlist_id === Vod_Context::$selected_playlist_id) {
            return;
        }

        hd_debug_print("the catalog of {$this->catalog_playlist_id} is dropped for " . Vod_Context::$selected_playlist_id, true);
        $this->catalog_rows = array();
        $this->catalog_movies = array();
        $this->catalog_key = null;
        $this->catalog_playlist_id = Vod_Context::$selected_playlist_id;
    }

    /**
     * Movies of the row, loaded if they are not yet. An empty result is not kept: it can be a failure of the request
     *
     * @param string $row_id
     * @return Short_Movie[]
     */
    protected function get_row_movies($row_id)
    {
        if (isset($this->catalog_movies[$row_id])) {
            return $this->catalog_movies[$row_id];
        }

        if (!isset($this->catalog_rows[$row_id])) {
            return array();
        }

        $row = $this->catalog_rows[$row_id];
        if (is_null($row['group'])) {
            // the first page always, a list opened by "show all" could have moved the page of this list
            $this->plugin->vod->reset_page_index($row['list_key']);
            $movies = array_slice($this->plugin->vod->getMovieList($row['list_key']), 0, self::ROW_TILES);
        } else {
            $movies = $this->load_local_group_movies($row_id, $row['group']);
        }

        if (!empty($movies)) {
            $this->catalog_movies[$row_id] = $movies;
        }

        return $movies;
    }

    /**
     * Favorites, history or the play list, the first ROW_TILES of them. The movies not loaded yet can be requests
     * to the provider, the screen and a key of the user wait for them: over the time limit the row goes on by the timer
     *
     * @param string $row_id
     * @param string $group_id
     * @return Short_Movie[]
     */
    protected function load_local_group_movies($row_id, $group_id)
    {
        $ids = array();
        if ($group_id === VOD_HISTORY_GROUP_ID) {
            foreach ($this->plugin->get_all_vod_history() as $movie_info) {
                if (!empty($movie_info)) {
                    $ids[] = $movie_info[COLUMN_MOVIE_ID];
                }
            }
        } else {
            $ids = $this->plugin->get_channels_order($group_id);
        }

        $ids = array_unique($ids);
        $this->catalog_rows[$row_id]['total'] = count($ids);

        $start = microtime(true);
        $movies = array();
        foreach ($ids as $movie_id) {
            if (count($movies) >= self::ROW_TILES) break;

            if (microtime(true) - $start > self::LOCAL_GROUP_TIME_LIMIT) {
                hd_debug_print("Local group $group_id is cut by the time limit: " . count($movies));
                $this->local_group_cut = true;
                break;
            }

            $movie = $this->plugin->vod->get_loaded_movie($movie_id);
            if (is_null($movie)) {
                // removed by the provider or its request failed: a stub keeps the place, it can be deleted from the group
                $movies[] = self::make_unavailable_movie($movie_id);
                continue;
            }

            $info = $movie->get_movie_info();
            $movies[] = new Short_Movie($movie_id, $info[PluginMovie::name], $info[PluginMovie::poster_url]);
        }

        return $movies;
    }

    /**
     * A movie of a local group the provider does not return
     *
     * @param string $movie_id
     * @return Short_Movie
     */
    public static function make_unavailable_movie($movie_id)
    {
        $movie = new Short_Movie($movie_id, TR::load('vod_movie_unavailable'), '', '|' . TR::load('vod_movie_unavailable_msg'));
        $movie->unavailable = true;
        return $movie;
    }

    /**
     * @param string $row_id
     * @param array $fav_ids favorite movie ids as keys
     * @param array $list_ids movie ids of the play list group as keys
     * @return array
     */
    protected function make_catalog_row($row_id, $fav_ids, $list_ids)
    {
        // all movies of the favorites row are favorites, no need to mark them
        if ($this->catalog_rows[$row_id]['group'] === VOD_FAV_GROUP_ID) {
            $fav_ids = array();
        }

        $items = array();
        foreach ($this->get_row_movies($row_id) as $i => $movie) {
            $items[] = Rows_Factory::add_regular_item($this->make_item_id($row_id, self::make_movie_item_tail($i, $movie)),
                self::get_rows_poster($movie), null, $this->get_rows_movie_stickers($movie, $fav_ids, $list_ids, $i === 0));
        }

        $show_all = null;
        if (empty($items)) {
            // ENTER on it tries again
            $items[] = Rows_Factory::add_regular_item($this->make_item_id($row_id, self::ITEM_NOTE), self::ROWS_FAILED_URL, TR::load('vod_catalog_row_failed'));
        } else if (is_null($this->catalog_rows[$row_id]['group']) || safe_get_value($this->catalog_rows[$row_id], 'total', 0) > self::ROW_TILES) {
            // a local group has "show all" only if the row does not hold all its movies, the end of a category is not known
            $items[] = Rows_Factory::add_regular_item($this->make_item_id($row_id, self::ITEM_MORE), self::MORE_ICON_URL, TR::load('vod_catalog_show_all'));
            $show_all = $this->make_show_all_action($row_id);
        }

        return $this->make_row_from_items(self::ITEMS_ROW_PREFIX . $row_id, $this->catalog_rows[$row_id]['title'],
            self::GROUP_PREFIX . $row_id, $items, $show_all);
    }

    /**
     * ENTER on the title of the row on the left runs it, without it ENTER moves the focus into the row
     *
     * @param string $row_id
     * @return array
     */
    protected function make_show_all_action($row_id)
    {
        return User_Input_Handler_Registry::create_action($this, self::ACTION_SHOW_ALL, null, array(LIST_IDX => $row_id));
    }

    /**
     * Row the firmware asks for by get_folder_rows()
     *
     * @param string $row_id
     * @return array
     */
    protected function make_stub_row($row_id)
    {
        $items = array();
        for ($i = 0; $i < self::ROW_STUBS; $i++) {
            $items[] = Rows_Factory::add_regular_item($this->make_item_id($row_id, self::ITEM_STUB . $i), self::ROWS_LOADING_URL);
        }

        // a category opens without its first page, the number of movies of a local group is not known yet
        $show_all = is_null($this->catalog_rows[$row_id]['group']) ? $this->make_show_all_action($row_id) : null;
        $row = $this->make_row_from_items(self::ITEMS_ROW_PREFIX . $row_id, $this->catalog_rows[$row_id]['title'],
            self::GROUP_PREFIX . $row_id, $items, $show_all);
        $row[PluginRow::options] = PLUGIN_ROW_OPT_LOADING;

        return $row;
    }

    /**
     * @param string $id
     * @param string $title
     * @param string $group_id
     * @param array $items
     * @param array|null $show_all_action
     * @return array
     */
    protected function make_row_from_items($id, $title, $group_id, $items, $show_all_action = null)
    {
        $template = Rows_Factory::regular_row_template(self::PARAMS_ID, $title, $group_id, null, $show_all_action,
            self::ROW_HEIGHT, self::ROW_INACTIVE_HEIGHT);
        $row = Rows_Factory::regular_row_from_template($template, $id, $items);
        $row[PluginRow::data][PluginRegularRow::inactive_left_padding] = 120;

        return $row;
    }

    /**
     * @param array $rows
     * @param bool $is_empty
     * @param string|null $initial_item_id the tile focused when the folder opens, null - the row titles on the left
     * @param string|null $initial_row_id the row of $initial_item_id
     * @return array
     */
    protected function get_catalog_pane($rows, $is_empty, $initial_item_id = null, $initial_row_id = null)
    {
        $pane = Rows_Factory::pane(
            $rows,
            null,
            Rows_Factory::focus(GCOMP_FOCUS_DEFAULT_CUT_IMAGE, GCOMP_FOCUS_DEFAULT_RECT),
            null,
            !$is_empty,
            false,
            // with the row titles on the left the shell focuses them by default (-1), a tile needs the focus off them
            is_null($initial_item_id) ? -1 : 0,
            $initial_item_id,
            $initial_row_id,
            0.89,
            0.0,
            // the compact view has room for more than one row: with -0.5 the shell put a focused row below the first one
            // ~14 px lower than the first row (r25), -0.6 keeps the title of the focused row as far from the hints
            $this->is_compact_view() ? -0.6 : -0.5,
            50
        );
        $pane[PluginRowsPane::horizontal_focus_end_min_offset] = 130;
        // the list of the rows on the left takes no more than a third of the screen (user's request): the shell adds
        // ~110 px of paddings to the header width here (560 gave a 670 px panel), 530 + 110 = 1920 / 3. A longer
        // title is drawn with a smaller font, down to header_min_font_size
        if (defined('PluginRowsPane::max_header_width')) {
            $pane[PluginRowsPane::max_header_width] = 530;
            $pane[PluginRowsPane::header_min_font_size] = 24;
        }

        $has_art = $this->is_rows_art_shown();
        Rows_Factory::pane_set_geometry(
            $pane,
            1920,
            1080,
            0,
            0,
            $this->get_rows_info_height(),
            0,
            $this->get_rows_info_width(),
            $this->get_rows_info_rect_height(),
            self::INFO_X,
            self::INFO_Y,
            $has_art ? self::ART_WIDTH : 0,
            $has_art ? self::ART_HEIGHT : 0
        );

        $def_params = Rows_Factory::variable_params(200, self::ROW_HEIGHT, 0, 190, 285, 7, 10, self::INFO_TEXT_COLOR, 28);
        $sel_params = Rows_Factory::variable_params(200, self::ROW_HEIGHT, 0, 200, 300, 0, 10, self::INFO_TITLE_COLOR, 28);
        $inactive_params = Rows_Factory::variable_params(200, self::ROW_INACTIVE_HEIGHT, 5, 190, 285, 0, 0, RowsItemsParams::inactive_caption_color, 28);
        $params = Rows_Factory::item_params($def_params, $sel_params, $inactive_params,
            self::ROWS_LOADING_URL, self::ROWS_FAILED_URL, 3, 3, Rows_Factory::margins(3, 3, 3, 4));
        Rows_Factory::set_item_params_template($pane, self::PARAMS_ID, $params);

        return $pane;
    }

    /**
     * Fingerprint of the pane of the saved catalogs in the current view: it changes with the geometry of the pane in
     * the code or with the view, see Starnet_Epfs_Handler::relayout_saved_vod_epfs()
     *
     * @return string
     */
    public function get_epf_pane_signature()
    {
        return md5(json_encode(array($this->get_catalog_pane(array(), false), $this->get_catalog_pane(array(), true))));
    }

    /**
     * A saved catalog (the epfs file of a media library) in the current view: the pane of the view and the view
     * mode in the tile ids, see make_item_id(). The rows are kept, no provider is asked
     *
     * @param array $view folder view decoded from the epfs file
     * @return array|null null - not a catalog
     */
    public function convert_epf_view($view)
    {
        if (!isset($view[PluginFolderView::data][PluginRowsFolderView::pane][PluginRowsPane::rows])) {
            return null;
        }

        $pane = $view[PluginFolderView::data][PluginRowsFolderView::pane];
        $mode = $this->is_compact_view() ? self::ITEM_ID_MODE_COMPACT : self::ITEM_ID_MODE_FULL;
        $rows = $pane[PluginRowsPane::rows];
        foreach ($rows as &$row) {
            if (!isset($row[PluginRow::data][PluginRegularRow::items])) continue;

            foreach ($row[PluginRow::data][PluginRegularRow::items] as &$item) {
                $id = (string)safe_get_value($item, PluginRegularItem::id, '');
                $pos = strrpos($id, ':');
                if ($pos === false || !isset($id[$pos + 1])) continue;

                $old_mode = $id[$pos + 1];
                if ($old_mode === self::ITEM_ID_MODE_COMPACT || $old_mode === self::ITEM_ID_MODE_FULL) {
                    $id[$pos + 1] = $mode;
                    $item[PluginRegularItem::id] = $id;
                }
            }
            unset($item);
        }
        unset($row);

        $view[PluginFolderView::data][PluginRowsFolderView::pane] =
            $this->get_catalog_pane($rows, empty($pane[PluginRowsPane::header_enabled]));
        return $view;
    }

    ///////////////////////////////////////////////////////////////////////
    // Items

    /**
     * The tile id of the rows view: the view mode is its part, see
     * Starnet_Vod_Movie_List_Screen::make_rows_item_id()
     *
     * @param string $row_id
     * @param string|int $tail
     * @return string
     */
    protected function make_item_id($row_id, $tail)
    {
        return $row_id . ':' . ($this->is_compact_view() ? self::ITEM_ID_MODE_COMPACT : self::ITEM_ID_MODE_FULL) . $tail;
    }

    /**
     * Tail of a movie tile id: its index in the row and a hash of the movie id. The shell keeps the info pane of a
     * tile by its id: the same index with another movie (a favorite added or removed) must be another tile
     *
     * @param int $index
     * @param Short_Movie $movie
     * @return string
     */
    protected static function make_movie_item_tail($index, $movie)
    {
        return $index . self::ITEM_MOVIE_SEP . substr(md5($movie->id), 0, 6);
    }

    /**
     * @param string $item_id
     * @return array row id, tail of the item id without the view mode
     */
    protected static function parse_item_id($item_id)
    {
        $pos = strrpos($item_id, ':');
        if ($pos === false) {
            return array('', '');
        }

        $tail = (string)substr($item_id, $pos + 1);
        $mode = (string)substr($tail, 0, 1);
        if ($mode === self::ITEM_ID_MODE_FULL || $mode === self::ITEM_ID_MODE_COMPACT) {
            // the mode is not needed to find the tile, see make_item_id()
            $tail = (string)substr($tail, 1);
        }

        return array((string)substr($item_id, 0, $pos), $tail);
    }

    /**
     * @inheritDoc
     */
    protected function get_rows_movie($item_id)
    {
        list($row_id, $tail) = self::parse_item_id($item_id);
        $hash = null;
        $pos = strpos($tail, self::ITEM_MOVIE_SEP);
        if ($pos !== false) {
            $hash = (string)substr($tail, $pos + 1);
            $tail = (string)substr($tail, 0, $pos);
        }
        if ($tail === '' || strspn($tail, '0123456789') !== strlen($tail)) {
            return null;
        }

        // the movies are lost in a fresh php process
        $this->ensure_catalog_rows();
        $movies = $this->get_row_movies($row_id);
        if (!isset($movies[(int)$tail])) {
            return null;
        }

        // a tile of a row that has changed since: another movie is at its place now
        $movie = $movies[(int)$tail];
        return is_null($hash) || $hash === substr(md5($movie->id), 0, 6) ? $movie : null;
    }

    /**
     * @inheritDoc
     */
    protected function update_rows_info($user_input)
    {
        if (!isset($user_input->item_id, $user_input->folder_key)) {
            return null;
        }

        list($row_id, $tail) = self::parse_item_id($user_input->item_id);
        if ($tail === self::ITEM_MORE) {
            $this->ensure_catalog_rows();
            if (!isset($this->catalog_rows[$row_id])) {
                return null;
            }

            // the title of the row
            return $this->make_rows_info_action($user_input, new Short_Movie('', $this->catalog_rows[$row_id]['title'], ''));
        }

        // a stub, a message
        $movie = $this->get_rows_movie($user_input->item_id);
        if (is_null($movie)) {
            return null;
        }

        $this->info_row_group = isset($this->catalog_rows[$row_id]) ? $this->catalog_rows[$row_id]['group'] : null;
        return $this->make_rows_info_action($user_input, $movie);
    }

    /**
     * The keys depend on the row of the movie, see the action map. The "show all" tile has none
     *
     * @inheritDoc
     */
    protected function get_rows_key_hints($movie)
    {
        if ($movie->id === '') {
            return array();
        }

        // a movie the provider does not return cannot be played, only deleted
        $hints = $movie->unavailable ? array($this->get_view_key_hint()) : array($this->get_play_key_hint(), $this->get_view_key_hint());
        if ($this->info_row_group === VOD_HISTORY_GROUP_ID) {
            $hints[] = array(PaneParams::fav_button_green, get_image_path('remove.png'), '');
        } else if ($this->is_filter_supported()) {
            $hints[] = array(PaneParams::fav_button_green, get_image_path('filter.png'), '');
        }

        if ($this->is_search_supported()) {
            $hints[] = array(PaneParams::fav_button_yellow, get_image_path('search.png'), '');
        }
        if ($this->is_favorite_toggle_allowed($movie)) {
            $hints[] = $this->get_favorite_key_hint($movie);
        }

        return $hints;
    }

    /**
     * @inheritDoc
     */
    protected function get_rows_art_mask()
    {
        return self::ROWS_ART_MASK_URL;
    }
}
