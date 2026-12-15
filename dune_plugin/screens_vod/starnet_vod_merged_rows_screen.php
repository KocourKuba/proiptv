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

require_once 'starnet_vod_catalog_screen.php';
require_once 'starnet_vod_merged_search_screen.php';

/**
 * The search in several media libraries in the rows view (r25+, started from the catalog of the TV section):
 * a catalog with a row per media library, its title is the name of the library and the number of the found movies.
 * The rows hold the first page collected by the search, "Show all" opens the own search list of the library that
 * pages the rest. Every movie belongs to its own playlist: its VOD context is selected before the movie is used.
 */
class Starnet_Vod_Merged_Rows_Screen extends Starnet_Vod_Catalog_Screen
{
    const ID = 'vod_merged_rows';

    /**
     * Result of the shown search: 'key' - media url string, 'libraries' - row index => playlist id, name, movies
     *
     * @var array|null
     */
    protected $merged;

    /**
     * The focused tile of the shown search: 'key' - media url string, 'row' - row index, 'tail' - tile in the row
     *
     * @var array|null
     */
    protected $focused;

    /**
     * The view switch reopens the folder (see ACTION_CHANGE_VIEW): the next view focuses the tile that had the focus,
     * otherwise the shell puts it on the row titles. The tile id has the view in it, so it is made anew
     *
     * @var bool
     */
    protected $restore_focus = false;

    /**
     * @param string $search_string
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
     * @return bool
     */
    protected function is_rows_view()
    {
        return true;
    }

    /**
     * @return array
     */
    protected function do_get_action_map()
    {
        $actions[GUI_EVENT_KEY_ENTER] = User_Input_Handler_Registry::create_action($this, ACTION_OPEN_FOLDER);
        $actions[GUI_EVENT_KEY_PLAY] = User_Input_Handler_Registry::create_action($this, ACTION_PLAY_ITEM);
        $actions[GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE);
        $actions[GUI_EVENT_KEY_A_RED] = User_Input_Handler_Registry::create_action($this, self::ACTION_CHANGE_VIEW);
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);

        $add_to_favorite = User_Input_Handler_Registry::create_action($this, ACTION_ADD_FAV);
        $actions[GUI_EVENT_KEY_D_BLUE] = $add_to_favorite;
        $actions[GUI_EVENT_KEY_DUNE] = $add_to_favorite;

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $control_id = $user_input->control_id;

        // a fresh php process has no result: it is read again from the media url of the folder
        // (plugin_rows_info_update has only folder_key: '<plugin name>:<media url of the folder>')
        $url_str = safe_get_value($user_input, 'parent_media_url');
        if (empty($url_str) && isset($user_input->folder_key)) {
            $pos = strpos($user_input->folder_key, ':');
            $url_str = $pos === false ? null : substr($user_input->folder_key, $pos + 1);
        }
        if (!empty($url_str)) {
            $this->load_merged(MediaURL::decode($url_str));
        }

        switch ($control_id) {
            case GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE:
                return $this->update_rows_info($user_input);

            case GUI_EVENT_KEY_POPUP_MENU:
                // the view switch and the favorites of the movie: the search result has no source, filter or reload of
                // its own. The row titles on the left (no selected item) have no menu
                if (!isset($user_input->selected_item_id)) {
                    return null;
                }
                // only the colour keys, in the key order: the view, the favorites. The movie selects the VOD context of
                // its playlist, the favorites are of its media library
                $key_items = array($this->make_view_menu_item());
                $movie = $this->get_rows_movie($user_input->selected_item_id);
                if (!is_null($movie)) {
                    $key_items[] = $this->make_favorite_menu_item($movie->id);
                }
                return Action_Factory::show_popup_menu(Control_Factory::compose_popup_menu(array(), $key_items));

            case self::ACTION_CHANGE_VIEW:
                $this->plugin->toggle_parameter(PARAM_VOD_CATALOG_COMPACT, false);
                $this->restore_focus = true;
                // the catalogs of the strip follow the view, as with the red key of a movie list: the shell rereads
                // the epfs files only for the pane it shows, so this screen is closed for the reread and opened again
                $catalog = User_Input_Handler_Registry::get_instance()->get_registered_handler(Starnet_Vod_Catalog_Screen::ID);
                if ($catalog instanceof Starnet_Vod_Catalog_Screen && Starnet_Epfs_Handler::switch_vod_epf_views($catalog)) {
                    return Action_Factory::close_and_run(
                        Action_Factory::reread_all_epfs(true, Action_Factory::open_folder($user_input->parent_media_url)));
                }
                return Action_Factory::invalidate_folders(array($user_input->parent_media_url));

            case self::ACTION_SHOW_ALL:
                return $this->open_library_search(safe_get_value($user_input, LIST_IDX));

            case ACTION_OPEN_FOLDER:
                if (!isset($user_input->selected_item_id)) {
                    return null;
                }

                list($row_id, $tail) = self::parse_item_id($user_input->selected_item_id);
                if ($tail === self::ITEM_MORE) {
                    return $this->open_library_search($row_id);
                }
                break;

            case ACTION_PLAY_ITEM:
            case ACTION_ADD_FAV:
                break;

            default:
                return null;
        }

        // the movie is found by get_rows_movie(), it selects the VOD context of the movie playlist
        return Starnet_Vod_Movie_List_Screen::handle_user_input($user_input, $plugin_cookies);
    }

    /**
     * The own search list of the media library: it pages the rest of the found movies
     *
     * @param string|null $row_id
     * @return array|null
     */
    protected function open_library_search($row_id)
    {
        if (is_null($this->merged) || !isset($this->merged['libraries'][(int)$row_id])) {
            return null;
        }

        $media_url = MediaURL::decode($this->merged['key']);
        $library = $this->merged['libraries'][(int)$row_id];
        return Starnet_Vod_Merged_Search_Screen::make_search_action($this->plugin,
            safe_get_value($media_url, 'search', ''), array($library['playlist_id']));
    }

    /**
     * @inheritDoc
     */
    public function get_folder_view_v2(MediaURL $media_url, $sel_state, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $this->load_merged($media_url);

        $rows = array(Rows_Factory::vgap_row(10, 10));
        foreach (array_keys($this->merged['libraries']) as $row_id) {
            $rows[] = Rows_Factory::title_row(self::TITLE_ROW_PREFIX . $row_id, $this->get_row_title($row_id),
                self::GROUP_PREFIX . $row_id, null, null, TitleRowsParams::width, self::TITLE_ROW_HEIGHT, 30, 100, 9);
            $rows[] = $this->make_library_row($row_id);
        }

        $is_empty = empty($this->merged['libraries']);
        if ($is_empty) {
            $rows[] = Rows_Factory::gcomps_row('empty',
                array(GComps_Factory::label_v2(GComp_Geom::place_center(), null,
                    TR::load($this->merged['lost'] ? 'vod_search_result_expired' : 'tv_screen_not_found'),
                    1, '#808080FF', 48)),
                '', 1920, 820);
        }
        $rows[] = Rows_Factory::vgap_row(80, 80);

        $initial_item_id = null;
        $initial_row_id = null;
        if ($this->restore_focus) {
            $this->restore_focus = false;
            $focused = $this->focused;
            if (!is_null($focused) && $focused['key'] === $this->merged['key']
                && isset($this->merged['libraries'][(int)$focused['row']])) {
                $initial_item_id = $this->make_item_id($focused['row'], $focused['tail']);
                $initial_row_id = self::ITEMS_ROW_PREFIX . $focused['row'];
            }
        }

        return array(
            PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
            PluginFolderView::multiple_views_supported => false,
            PluginFolderView::folder_type => null,
            PluginFolderView::archive => null,
            PluginFolderView::data => array(
                PluginRowsFolderView::pane => $this->get_catalog_pane($rows, $is_empty, $initial_item_id, $initial_row_id),
                PluginRowsFolderView::actions => $this->get_action_map($media_url, $plugin_cookies),
                PluginRowsFolderView::timer => null,
                PluginRowsFolderView::sel_state => $sel_state,
            )
        );
    }

    /**
     * All rows are given by the view, a row asked again is built anew
     *
     * @inheritDoc
     */
    public function get_folder_rows(MediaURL $media_url, $row_ids)
    {
        hd_debug_print(null, true);

        $this->load_merged($media_url);
        $rows = array();
        $prefix_len = strlen(self::ITEMS_ROW_PREFIX);
        foreach ($row_ids as $id) {
            $row_id = (string)substr((string)$id, $prefix_len);
            if (isset($this->merged['libraries'][(int)$row_id])) {
                $rows[] = $this->make_library_row($row_id);
            } else {
                // every asked id needs a row, otherwise the shell asks again endlessly
                $rows[] = Rows_Factory::empty_reply_row((string)$id);
            }
        }

        return array(PluginFolderRows::rows => $rows);
    }

    /**
     * The search result of the media url, read again in a fresh php process from the collected search
     *
     * @param MediaURL $media_url
     * @return void
     */
    protected function load_merged(MediaURL $media_url)
    {
        $key = $media_url->get_raw_string();
        // a lost result is read again: the search may have been run again since then
        if (!is_null($this->merged) && $this->merged['key'] === $key && !$this->merged['lost']) {
            return;
        }

        $libraries = array();
        foreach (Starnet_Vod_Merged_Search_Screen::get_collected_libraries($this->plugin,
            safe_get_value($media_url, 'search', ''),
            explode(',', safe_get_value($media_url, 'playlists', ''))) as $playlist_id => $library) {
            $libraries[] = array('playlist_id' => (string)$playlist_id, 'name' => $library['name'], 'movies' => $library['movies']);
        }

        $this->merged = array('key' => $key, 'libraries' => $libraries,
            'lost' => Starnet_Vod_Merged_Search_Screen::is_lost_search());
    }

    /**
     * Name of the media library and the number of its found movies
     *
     * @param string|int $row_id
     * @return string
     */
    protected function get_row_title($row_id)
    {
        $library = $this->merged['libraries'][(int)$row_id];
        return $library['name'] . ' (' . count($library['movies']) . ')';
    }

    /**
     * The found movies of the media library, "Show all" at the end
     *
     * @param string|int $row_id
     * @return array
     */
    protected function make_library_row($row_id)
    {
        $library = $this->merged['libraries'][(int)$row_id];

        // favorites, the play list and the viewing progress belong to the playlist of the library
        $this->rows_last_viewed = null;
        if ($this->plugin->select_vod_playlist($library['playlist_id'])) {
            $fav_ids = array_flip($this->plugin->get_channels_order(VOD_FAV_GROUP_ID));
            $list_ids = $this->get_list_ids();
        } else {
            $fav_ids = array();
            $list_ids = array();
        }

        $items = array();
        foreach ($library['movies'] as $i => $movie) {
            $items[] = Rows_Factory::add_regular_item($this->make_item_id($row_id, $i), self::get_rows_poster($movie), null,
                $this->get_rows_movie_stickers($movie, $fav_ids, $list_ids, $i === 0));
        }
        $this->rows_last_viewed = null;

        $items[] = Rows_Factory::add_regular_item($this->make_item_id($row_id, self::ITEM_MORE), self::MORE_ICON_URL,
            TR::load('vod_catalog_show_all'));

        return $this->make_row_from_items(self::ITEMS_ROW_PREFIX . $row_id, $this->get_row_title($row_id),
            self::GROUP_PREFIX . $row_id, $items, $this->make_show_all_action($row_id));
    }

    /**
     * The movie of the tile; the VOD context of its playlist is selected, so the info, the card, the playback and
     * the favorites use its media library
     *
     * @inheritDoc
     */
    protected function get_rows_movie($item_id)
    {
        list($row_id, $tail) = self::parse_item_id($item_id);
        if ($tail === '' || strspn($tail, '0123456789') !== strlen($tail)
            || is_null($this->merged) || !isset($this->merged['libraries'][(int)$row_id])) {
            return null;
        }

        $library = $this->merged['libraries'][(int)$row_id];
        if (!isset($library['movies'][(int)$tail]) || !$this->plugin->select_vod_playlist($library['playlist_id'])) {
            return null;
        }

        return $library['movies'][(int)$tail];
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
        if (!is_null($this->merged)) {
            $this->focused = array('key' => $this->merged['key'], 'row' => $row_id, 'tail' => $tail);
        }

        if ($tail === self::ITEM_MORE) {
            if (is_null($this->merged) || !isset($this->merged['libraries'][(int)$row_id])) {
                return null;
            }

            // the title of the row
            return $this->make_rows_info_action($user_input, new Short_Movie('', $this->get_row_title($row_id), ''));
        }

        $movie = $this->get_rows_movie($user_input->item_id);
        if (is_null($movie)) {
            return null;
        }

        $this->info_row_group = null;
        return $this->make_rows_info_action($user_input, $movie);
    }

    /**
     * The view switch and the favorites, the search result has no filter and no search of its own
     *
     * @inheritDoc
     */
    protected function get_rows_key_hints($movie)
    {
        if ($movie->id === '') {
            return array();
        }

        return array(
            $this->get_play_key_hint(),
            $this->get_view_key_hint(),
            $this->get_favorite_key_hint($movie),
        );
    }
}
