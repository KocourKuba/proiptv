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

require_once 'lib/abstract_preloaded_regular_screen.php';
require_once 'lib/user_input_handler_registry.php';

class Starnet_Vod_Search_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'search_screen';
    const SEARCH_ICON_PATH = 'plugin_file://icons/icon_search.png';

    /**
     * Get MediaURL string representation (json encoded)
     * *
     * @param string $group_id
     * @return false|string
     */
    public static function make_group_media_url_str($group_id)
    {
        return MediaURL::encode(Vod_Context::add_playlist_id(array(PARAM_SCREEN_ID => static::ID, PARAM_GROUP_ID => $group_id)));
    }

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        return $this->do_get_action_map();
    }

    /**
     * @return array
     */
    protected function do_get_action_map()
    {
        hd_debug_print(null, true);

        $actions[GUI_EVENT_KEY_ENTER] = User_Input_Handler_Registry::create_action($this,
            ACTION_SHOW_SEARCH_DLG, null, array(ACTION_SEARCH => ACTION_OPEN_FOLDER));
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);
        $actions[GUI_EVENT_KEY_STOP] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_STOP);
        $actions[GUI_EVENT_KEY_CLEAR] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_CLEAR, TR::t('delete'));

        $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_UP, TR::t('up'));
        $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DOWN, TR::t('down'));
        $actions[GUI_EVENT_KEY_D_BLUE] = User_Input_Handler_Registry::create_action($this, ACTION_ITEMS_EDIT, TR::t('edit'));

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $parent_media_url = MediaURL::decode($user_input->parent_media_url);
        $sel_ndx = $user_input->sel_ndx;
        // query of the selected history item, null on 'New search'
        $history_item = self::get_history_item($user_input);
        switch ($user_input->control_id) {
            case ACTION_SHOW_SEARCH_DLG:
                if (!isset($user_input->parent_media_url)) break;

                if ($history_item !== null && $user_input->{ACTION_SEARCH} === ACTION_OPEN_FOLDER) {
                    return $this->make_run_search_action($user_input, $history_item);
                }

                if ($history_item !== null && $user_input->{ACTION_SEARCH} === ACTION_ITEMS_EDIT) {
                    $search_string = $history_item;
                    $edited = $history_item;
                } else {
                    $edited = '';
                    // the query typed last time, so the same search does not have to be typed again
                    $search_string = $this->plugin->get_parameter(PARAM_LAST_VOD_SEARCH, '');
                }

                $defs = array();
                // the edited query is replaced by the typed one, an empty string adds a new query
                $params = array(ACTION_ITEMS_EDIT => $edited);
                Control_Factory::add_text_field($defs, $this, ACTION_NEW_SEARCH, '', $search_string,
                    false, false, true, true,
                    Control_Factory::DLG_MAX_CONTROLS_WIDTH, false, true, $params);
                Control_Factory::add_vgap($defs, 500);

                return Action_Factory::show_dialog($defs, TR::t('search'));

            case ACTION_NEW_SEARCH:
                $search_string = $user_input->{ACTION_NEW_SEARCH};
                $last_search = trim($search_string);
                if ($last_search === '') {
                    // nothing to search: the dialog stays open, no empty item in the search list
                    return null;
                }

                // the next search dialog starts with this query
                $this->plugin->set_parameter(PARAM_LAST_VOD_SEARCH, $last_search);

                hd_debug_print("search string: $search_string", true);
                $this->save_history_query($search_string, (string)safe_get_value($user_input, ACTION_ITEMS_EDIT, ''));
                $action = $this->make_run_search_action($user_input, $search_string);

                return Action_Factory::close_dialog_and_run(Action_Factory::invalidate_folders(array($user_input->parent_media_url), $action));

            case GUI_EVENT_KEY_POPUP_MENU:
                if ($history_item === null) break;

                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_DELETE, TR::t('delete_clear'), 'brush.png');
                return Action_Factory::show_popup_menu($menu_items);

            case ACTION_ITEMS_EDIT:
                // 'New search' is not editable: editing it stored the '##search##' marker as a query
                if ($history_item === null) break;

                return User_Input_Handler_Registry::create_action($this,
                    ACTION_SHOW_SEARCH_DLG,
                    null,
                    array(ACTION_SEARCH => ACTION_ITEMS_EDIT)
                );

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
            case ACTION_ITEM_DELETE:
            case GUI_EVENT_KEY_CLEAR:
                if ($history_item === null) break;

                switch ($user_input->control_id) {
                    case ACTION_ITEM_UP:
                        $sel_ndx--;
                        if ($sel_ndx < 1) {
                            return null;
                        }
                        $this->move_history_query($history_item, Ordered_Array::UP);
                        break;

                    case ACTION_ITEM_DOWN:
                        $max_sel = count($this->get_history_queries()) + 1;
                        ++$sel_ndx;
                        if ($sel_ndx > $max_sel) {
                            return null;
                        }
                        $this->move_history_query($history_item, Ordered_Array::DOWN);
                        break;

                    default: // ACTION_ITEM_DELETE, GUI_EVENT_KEY_CLEAR
                        $this->remove_history_query($history_item);
                        break;
                }

                return $this->invalidate_current_folder($parent_media_url, $plugin_cookies, $sel_ndx);
        }

        return null;
    }

    /**
     * Query of the selected search history item. 'New search' is always the first item and is told apart
     * by its position: a stored query may be anything, even the '##search##' marker of 'New search'
     *
     * @param object $user_input
     * @return string|null null when 'New search' or nothing is selected
     */
    private static function get_history_item($user_input)
    {
        if (!isset($user_input->selected_media_url, $user_input->sel_ndx) || (int)$user_input->sel_ndx < 1) {
            return null;
        }

        $media_url = MediaURL::decode($user_input->selected_media_url);
        return isset($media_url->genre_id) ? (string)$media_url->genre_id : null;
    }

    ///////////////////////////////////////////////////////////////////////
    // The search history and the search itself: the search in all media libraries
    // (Starnet_Vod_Merged_Search_History_Screen) keeps its own history and runs its own search

    /**
     * Queries of the search history in the shown order
     *
     * @return string[]
     */
    protected function get_history_queries()
    {
        $queries = array();
        foreach ($this->plugin->get_settings_values(VOD_SEARCH_LIST) as $item_row) {
            if (!empty($item_row)) {
                $queries[] = (string)$item_row[COLUMN_ITEM];
            }
        }

        return $queries;
    }

    /**
     * Adds the query to the end of the history or replaces the edited one with it
     *
     * @param string $query
     * @param string $edited the edited query, empty string for a new one
     * @return void
     */
    protected function save_history_query($query, $edited)
    {
        $id = $edited === '' ? false : $this->plugin->get_settings_value_id(VOD_SEARCH_LIST, $edited);
        $this->plugin->set_settings_value(VOD_SEARCH_LIST, $query, empty($id) ? -1 : (int)$id);
    }

    /**
     * @param string $query
     * @return void
     */
    protected function remove_history_query($query)
    {
        $this->plugin->remove_settings_value(VOD_SEARCH_LIST, $query);
    }

    /**
     * @param string $query
     * @param int $direction Ordered_Array::UP or Ordered_Array::DOWN
     * @return void
     */
    protected function move_history_query($query, $direction)
    {
        $this->plugin->arrange_settings_values(VOD_SEARCH_LIST, $query, $direction);
    }

    /**
     * Media url of a history item, the query is its genre_id (Vod_Category::FLAG_SEARCH for 'New search')
     *
     * @param string $query
     * @return string
     */
    protected function make_item_media_url_str($query)
    {
        return Starnet_Vod_Movie_List_Screen::make_vod_media_url_str(Vod_Category::FLAG_SEARCH, $query);
    }

    /**
     * Search of the query in the media library of this screen
     *
     * @param object $user_input
     * @param string $query
     * @return array|null
     */
    protected function make_run_search_action($user_input, $query)
    {
        return Starnet_Vod_Movie_List_Screen::make_search_action($this->plugin, $query, TR::t('search__1', $query));
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        $items[] = array(
            PluginRegularFolderItem::media_url => $this->make_item_media_url_str(Vod_Category::FLAG_SEARCH),
            PluginRegularFolderItem::caption => TR::t('new_search'),
            PluginRegularFolderItem::view_item_params => array(
                ViewItemParams::icon_path => self::SEARCH_ICON_PATH,
                ViewItemParams::item_detailed_icon_path => self::SEARCH_ICON_PATH,
            ),
        );

        foreach ($this->get_history_queries() as $query) {
            $items[] = array(
                PluginRegularFolderItem::media_url => $this->make_item_media_url_str($query),
                PluginRegularFolderItem::caption => TR::t('search__1', $query),
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::icon_path => self::SEARCH_ICON_PATH,
                    ViewItemParams::item_detailed_icon_path => self::SEARCH_ICON_PATH,
                ),
            );
        }

        return $items;
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_LIST_1X11_SMALL_INFO,
        VIEW_LIST_1X11_INFO,
    );
}
