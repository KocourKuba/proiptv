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

/**
 * Search history of the media library as a dialog: 'New search' and the saved queries are buttons, OK on a query
 * searches it again. The popup menu of a query edits, moves and deletes it; the keys do the same: CLEAR deletes,
 * LEFT and RIGHT move it up and down, blue edits. UP/DOWN past the first or the last row of a page turn the page. The search in all media libraries (Starnet_Vod_Merged_Search_History_Screen)
 * and the filters of the media library (Starnet_Vod_Filter_Screen) show the same dialog with their own list.
 * The screen has no folder of its own, it is only the handler of the dialogs.
 */
class Starnet_Vod_Search_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'search_screen';

    // shows the search history dialog, or the input dialog of a new query when the history is empty
    const ACTION_SHOW_HISTORY = 'show_search_history';
    // control name of a query button: prefix and index of the query in the history
    const CONTROL_QUERY = 'search_query_';
    // control name of the 'New search' button: prefix and the page it is shown on
    const CONTROL_NEW_SEARCH = 'search_new_';
    // index of the query in the history, for the items of the popup menu
    const PARAM_QUERY_IDX = 'query_idx';
    // the input dialog is opened over the history dialog: the search closes both
    const PARAM_OVER_HISTORY = 'over_history';

    // the list looks like the dialogs of the shell (choose_tv_app of shell_ext)
    const DLG_BUTTON_WIDTH = 1000;
    const DLG_BUTTON_HEIGHT = 44;
    const DLG_ROW_STEP = 69; // a button row with the spacing, measured on the screen
    const DLG_MAX_HEIGHT = 1137; // 875 of choose_tv_app + 30%
    // the dialog has no fixed area: the queries are shown by pages, so the list does not scroll and the hints of
    // the keys below it are always seen; P+/P- turn the pages
    const QUERIES_PER_PAGE = 10;

    const KEY_GREEN_ICON = 'gui_skin://special_icons/controls_button_green.aai';
    const KEY_YELLOW_ICON = 'gui_skin://special_icons/controls_button_yellow.aai';
    const KEY_BLUE_ICON = 'gui_skin://special_icons/controls_button_blue.aai';
    const KEY_CLEAR_ICON = 'gui_skin://special_icons/controls_button_clear.aai';
    const KEY_POPUP_ICON = 'gui_skin://special_icons/controls_button_pop_up_icon_only.aai';
    const KEY_ENTER_ICON = 'gui_skin://special_icons/controls_button_enter.aai';
    const KEY_P_MINUS_ICON = 'gui_skin://special_icons/controls_button_p_minus.aai';
    const KEY_P_PLUS_ICON = 'gui_skin://special_icons/controls_button_p_plus.aai';

    /**
     * Action that shows the search history dialog of the media library
     *
     * @param string|null $playlist_id playlist of the media library, null - the selected VOD context
     * @return array|null
     */
    public static function make_show_history_action($playlist_id = null)
    {
        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW_HISTORY, null,
            Vod_Context::add_playlist_id(array(), $playlist_id));
    }

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        return array();
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $control_id = $user_input->control_id;
        $context = $this->get_context_params($user_input);

        if (strpos($control_id, self::CONTROL_NEW_SEARCH) === 0) {
            // 'New search' button of the history dialog
            return $this->make_input_dialog($context, '', true);
        }

        if (strpos($control_id, self::CONTROL_QUERY) === 0) {
            $query = $this->get_query((int)substr($control_id, strlen(self::CONTROL_QUERY)));
            if ($query === null) {
                return null;
            }

            return Action_Factory::close_dialog_and_run($this->make_run_search_action($user_input, $query));
        }

        switch ($control_id) {
            case self::ACTION_SHOW_HISTORY:
                $queries = $this->get_history_queries();
                if (empty($queries)) {
                    return $this->make_input_dialog($context, '', false);
                }

                return $this->make_history_dialog($context);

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

                $action = Action_Factory::close_dialog_and_run($this->make_run_search_action($user_input, $search_string));
                if (safe_get_value($user_input, self::PARAM_OVER_HISTORY)) {
                    $action = Action_Factory::close_dialog_and_run($action);
                }
                return $action;

            case GUI_EVENT_KEY_POPUP_MENU:
                $idx = $this->get_selected_query_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                // delete, then the color key; LEFT and RIGHT that move the query have no items
                $params = $context;
                $params[self::PARAM_QUERY_IDX] = $idx;
                $menu_items = array();
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    ACTION_ITEM_DELETE, TR::t('delete_clear'), 'brush.png', $params);
                $menu_items[] = Control_Factory::menu_separator();
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    ACTION_ITEMS_EDIT, TR::t('edit'), self::KEY_BLUE_ICON, $params);
                return Action_Factory::show_popup_menu($menu_items);

            case ACTION_ITEMS_EDIT:
                $idx = $this->get_selected_query_idx($user_input);
                $query = $idx === null ? null : $this->get_query($idx);
                if ($query === null) {
                    return null;
                }

                return $this->make_input_dialog($context, $query, true);

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
            case ACTION_ITEM_DELETE:
                $idx = $this->get_selected_query_idx($user_input);
                $query = $idx === null ? null : $this->get_query($idx);
                if ($query === null) {
                    return null;
                }

                $count = count($this->get_history_queries());
                if ($control_id === ACTION_ITEM_UP) {
                    if ($idx === 0) {
                        return null;
                    }
                    $this->move_history_query($query, Ordered_Array::UP);
                    $idx--;
                } else if ($control_id === ACTION_ITEM_DOWN) {
                    if ($idx >= $count - 1) {
                        return null;
                    }
                    $this->move_history_query($query, Ordered_Array::DOWN);
                    $idx++;
                } else {
                    $this->remove_history_query($query);
                    // the focus stays in place, on the new last query when the last one is deleted
                    $idx = min($idx, $count - 2);
                }

                return $this->reset_history_dialog($context, $idx);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                // the keys in the actions map of a dialog replace its own navigation: the plugin moves the focus.
                // 'New search' is above the queries of every page: UP from it and DOWN from the last query of a page
                // turn the page
                $count = count($this->get_history_queries());
                $idx = $this->get_selected_query_idx($user_input);
                if ($control_id === GUI_EVENT_KEY_UP) {
                    if ($idx === null) {
                        $page = $this->get_selected_page($user_input);
                        return $page === 0 ? null : $this->reset_history_dialog($context, $page * self::QUERIES_PER_PAGE - 1);
                    }
                    if ($idx % self::QUERIES_PER_PAGE === 0) {
                        return Action_Factory::reset_controls(
                            $this->get_history_defs($context, (int)($idx / self::QUERIES_PER_PAGE)), null, 0);
                    }
                    return $this->reset_history_dialog($context, $idx - 1);
                }

                $new_idx = $idx === null ? $this->get_selected_page($user_input) * self::QUERIES_PER_PAGE : $idx + 1;
                return $new_idx < $count ? $this->reset_history_dialog($context, $new_idx) : null;

            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                $count = count($this->get_history_queries());
                $page = $this->get_selected_page($user_input);
                // the dialog gets the P keys swapped: GUI_EVENT_KEY_P_PLUS comes from the P- key of the remote
                $new_page = $page + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                $idx = $this->get_selected_query_idx($user_input);
                if ($new_page < 0) {
                    // no page before the first one: the focus goes to the first row, 'New search'
                    return $idx === null ? null
                        : Action_Factory::reset_controls($this->get_history_defs($context), null, 0);
                }
                if ($new_page >= self::get_pages_count($count)) {
                    // no page after the last one: the focus goes to the last query
                    return ($count === 0 || $idx === $count - 1) ? null : $this->reset_history_dialog($context, $count - 1);
                }

                // the focus keeps its row: 'New search' or the same row of the queries of the other page
                $sel_ndx = 0;
                if ($idx !== null) {
                    $last_row = $count - 1 - $new_page * self::QUERIES_PER_PAGE;
                    $sel_ndx = 1 + min($idx - $page * self::QUERIES_PER_PAGE, $last_row);
                }

                return Action_Factory::reset_controls($this->get_history_defs($context, $new_page), null, $sel_ndx);
        }

        return null;
    }

    /**
     * Params every action of the dialogs carries: the handler of the next action selects the same VOD context
     * by them (see Default_Dune_Plugin::handle_user_input())
     *
     * @param object $user_input
     * @return array
     */
    protected function get_context_params($user_input)
    {
        return Vod_Context::add_playlist_id(array(), safe_get_value($user_input, PARAM_PLAYLIST_ID));
    }

    /**
     * @return string
     */
    protected function get_dialog_title()
    {
        return TR::t(VOD_SEARCH_GROUP_CAPTION);
    }

    /**
     * Caption of the first button of the dialog, the new query
     *
     * @return string
     */
    protected function get_new_button_caption()
    {
        return TR::t('new_search');
    }

    /**
     * @return string
     */
    protected function get_new_button_icon()
    {
        return get_image_path('search.png');
    }

    /**
     * Text of the button of a saved query
     *
     * @param string $query
     * @return string
     */
    protected function get_query_caption($query)
    {
        return $query;
    }

    /**
     * @param array $context
     * @return array
     */
    protected function make_history_dialog($context)
    {
        $actions = array(
            GUI_EVENT_KEY_POPUP_MENU => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU, null, $context),
            GUI_EVENT_KEY_CLEAR => User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DELETE, null, $context),
            GUI_EVENT_KEY_LEFT => User_Input_Handler_Registry::create_action($this, ACTION_ITEM_UP, null, $context),
            GUI_EVENT_KEY_RIGHT => User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DOWN, null, $context),
            GUI_EVENT_KEY_UP => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_UP, null, $context),
            GUI_EVENT_KEY_DOWN => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_DOWN, null, $context),
            GUI_EVENT_KEY_D_BLUE => User_Input_Handler_Registry::create_action($this, ACTION_ITEMS_EDIT, null, $context),
            GUI_EVENT_KEY_P_PLUS => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_P_PLUS, null, $context),
            GUI_EVENT_KEY_P_MINUS => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_P_MINUS, null, $context),
        );

        return Action_Factory::show_dialog($this->get_history_defs($context), $this->get_dialog_title(), 0, true,
            array(
                'initial_sel_ndx' => 0,
                'actions' => $actions,
                'max_height' => self::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * The history dialog shows the page of the query with the focus on it, 'New search' if there are no queries
     *
     * @param array $context
     * @param int $idx index of the query in the history, -1 - no queries left
     * @return array
     */
    protected function reset_history_dialog($context, $idx)
    {
        if ($idx < 0) {
            return Action_Factory::reset_controls($this->get_history_defs($context), null, 0);
        }

        $page = (int)floor($idx / self::QUERIES_PER_PAGE);
        // 'New search' is the first button of the page, the queries follow it
        return Action_Factory::reset_controls($this->get_history_defs($context, $page), null,
            $idx - $page * self::QUERIES_PER_PAGE + 1);
    }

    /**
     * @param int $count number of the queries
     * @return int
     */
    private static function get_pages_count($count)
    {
        return max(1, (int)ceil($count / self::QUERIES_PER_PAGE));
    }

    /**
     * Page of the dialog by its focused button
     *
     * @param object $user_input
     * @return int
     */
    private function get_selected_page($user_input)
    {
        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_NEW_SEARCH) === 0) {
            return (int)substr($control_id, strlen(self::CONTROL_NEW_SEARCH));
        }

        $idx = $this->get_selected_query_idx($user_input);
        return $idx === null ? 0 : (int)floor($idx / self::QUERIES_PER_PAGE);
    }

    /**
     * Buttons of a page of the history dialog: 'New search' and the queries of the page, the hints of the keys below
     *
     * @param array $context
     * @param int $page
     * @return array
     */
    protected function get_history_defs($context, $page = 0)
    {
        $queries = $this->get_history_queries();
        $pages = self::get_pages_count(count($queries));
        $page = max(0, min($page, $pages - 1));

        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_NEW_SEARCH . $page,
            self::make_button_caption($this->get_new_button_caption(), $this->get_new_button_icon()), $context,
            self::DLG_BUTTON_WIDTH, self::DLG_BUTTON_HEIGHT);

        foreach (array_slice($queries, $page * self::QUERIES_PER_PAGE, self::QUERIES_PER_PAGE, true) as $idx => $query) {
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_QUERY . $idx,
                self::make_button_caption(htmlspecialchars($this->get_query_caption($query), ENT_QUOTES, 'UTF-8')), $context,
                self::DLG_BUTTON_WIDTH, self::DLG_BUTTON_HEIGHT);
        }

        if (!empty($queries)) {
            // the keys of a query, in the order of the color keys; the popup menu has the same actions
            // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
            $missing = 0;
            if ($pages > 1) {
                $missing = self::QUERIES_PER_PAGE - min(self::QUERIES_PER_PAGE, count($queries) - $page * self::QUERIES_PER_PAGE);
            }
            Control_Factory::add_vgap($defs, 20 + $missing * self::DLG_ROW_STEP);
            // the arrows that move a query, edit, the popup menu and delete: icons only
            Control_Factory::add_smart_label($defs, self::make_key_hints(array(
                array(null, array(get_image_path('arrow_left_btn.png'), get_image_path('arrow_up.png')), null),
                array(null, array(get_image_path('arrow_right_btn.png'), get_image_path('arrow_down.png')), null),
                array(self::KEY_BLUE_ICON, get_image_path('edit.png'), null),
                array(self::KEY_POPUP_ICON, null, null),
                array(self::KEY_CLEAR_ICON, null, null),
            ), $page, $pages));
        }

        return $defs;
    }

    /**
     * Smart label markup of the key hints below a list of buttons, the page number at the end when there are
     * several pages. Also used by the playlists dialog (Starnet_Edit_Playlists_Screen)
     *
     * @param array $hints array(key icon or null, picture (or array of pictures) of the key or the action or null,
     *                     translation key of its word or null); the pictures and the word can be shown together
     * @param int $page
     * @param int $pages
     * @param int $gap gap between the hints, a smaller one fits more hints into the width of the dialog
     * @return string
     */
    public static function make_key_hints($hints, $page, $pages, $gap = 30)
    {
        $text = '';
        foreach ($hints as $hint) {
            $text .= $text === '' ? '' : "<gap width=\"$gap\"/>";
            $items = array();
            if ($hint[0] !== null) {
                $items[] = "<icon dy=\"-6\">$hint[0]</icon>";
            }
            foreach ($hint[1] === null ? array() : (array)$hint[1] as $picture) {
                $items[] = "<icon width=\"32\" height=\"32\" dy=\"0\">$picture</icon>";
            }
            if ($hint[2] !== null) {
                // translated by the plugin: r22 translates a %tr% marker but lays out the width of the marker itself,
                // the items after it move right and the page number is cut at the edge of the dialog
                $items[] = '<text size="small">' . htmlspecialchars(TR::load($hint[2]), ENT_QUOTES, 'UTF-8') . '</text>';
            }
            $text .= implode('<gap width="10"/>', $items);
        }
        if ($pages > 1) {
            $text .= "<gap width=\"$gap\"/>" . '<icon dy="-6">' . self::KEY_P_PLUS_ICON . '</icon><gap width="6"/>'
                . '<icon dy="-6">' . self::KEY_P_MINUS_ICON . '</icon><gap width="10"/>'
                . '<text size="small">' . ($page + 1) . '/' . $pages . '</text>';
        }

        return $text;
    }

    /**
     * Caption of a list button: smart label markup of the text, with the icon before it and the icons after it
     *
     * @param string $text escaped text or a %tr% marker
     * @param string|null $icon
     * @param string[] $tail_icons
     * @param bool|string|null $checked an item of a choice: true - the check mark of the chosen one, false - the same
     *        gap for another one, a string - the image of another mark in the column of the check mark
     * @param int|null $color DEF_LABEL_TEXT_COLOR_xxx of the text, null - the default one
     * @return string
     */
    public static function make_button_caption($text, $icon = null, $tail_icons = array(), $checked = null, $color = null)
    {
        // the items of a smart label are aligned by their top: the icons are moved down to the middle of the text
        $caption = '<gap width="10"/>';
        if ($checked !== null) {
            if (is_string($checked)) {
                $mark = $checked;
            } else {
                $mark = $checked ? get_image_path('check.png') : null;
            }
            $caption .= $mark === null ? '<gap width="32"/>' : '<icon width="32" height="32" dy="8">' . $mark . '</icon>';
            $caption .= '<gap width="10"/>';
        }
        if (!empty($icon)) {
            $caption .= '<icon width="40" height="40" dy="4">' . $icon . '</icon><gap width="10"/>';
        }

        $color_attr = $color === null ? '' : " color=\"$color\"";
        $caption .= "<text dy=\"0\"$color_attr>$text</text>";
        foreach ($tail_icons as $tail_icon) {
            $caption .= '<gap width="15"/><icon width="32" height="32" dy="8">' . $tail_icon . '</icon>';
        }

        return $caption;
    }

    /**
     * Input dialog of a new or an edited query
     *
     * @param array $context
     * @param string $edited the edited query, empty string for a new one
     * @param bool $over_history the dialog is opened over the history dialog
     * @return array
     */
    protected function make_input_dialog($context, $edited, $over_history)
    {
        // a new query starts with the one typed last time, so the same search does not have to be typed again
        $search_string = $edited !== '' ? $edited : $this->plugin->get_parameter(PARAM_LAST_VOD_SEARCH, '');

        // the edited query is replaced by the typed one, an empty string adds a new query
        $params = $context;
        $params[ACTION_ITEMS_EDIT] = $edited;
        $params[self::PARAM_OVER_HISTORY] = $over_history ? 1 : 0;

        $defs = array();
        Control_Factory::add_text_field($defs, $this, ACTION_NEW_SEARCH, '', $search_string,
            false, false, true, true,
            Control_Factory::DLG_MAX_CONTROLS_WIDTH, false, true, $params);
        Control_Factory::add_vgap($defs, 500);

        return Action_Factory::show_dialog($defs, TR::t('search'));
    }

    /**
     * Index of the query the action is about: from the popup menu item or the focused button of the dialog
     *
     * @param object $user_input
     * @return int|null null when 'New search' or nothing is focused
     */
    protected function get_selected_query_idx($user_input)
    {
        if (isset($user_input->{self::PARAM_QUERY_IDX})) {
            return (int)$user_input->{self::PARAM_QUERY_IDX};
        }

        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_QUERY) !== 0) {
            return null;
        }

        return (int)substr($control_id, strlen(self::CONTROL_QUERY));
    }

    /**
     * @param int $idx
     * @return string|null
     */
    protected function get_query($idx)
    {
        $queries = $this->get_history_queries();
        return isset($queries[$idx]) ? $queries[$idx] : null;
    }

    ///////////////////////////////////////////////////////////////////////
    // The search history and the search itself: the search in all media libraries
    // (Starnet_Vod_Merged_Search_History_Screen) keeps its own history and runs its own search

    /**
     * Settings list that keeps the queries
     *
     * @return string
     */
    protected function get_history_list()
    {
        return VOD_SEARCH_LIST;
    }

    /**
     * Queries of the search history in the shown order
     *
     * @return string[]
     */
    protected function get_history_queries()
    {
        $queries = array();
        foreach ($this->plugin->get_settings_values($this->get_history_list()) as $item_row) {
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
        $id = $edited === '' ? false : $this->plugin->get_settings_value_id($this->get_history_list(), $edited);
        $this->plugin->set_settings_value($this->get_history_list(), $query, empty($id) ? -1 : (int)$id);
    }

    /**
     * @param string $query
     * @return void
     */
    protected function remove_history_query($query)
    {
        $this->plugin->remove_settings_value($this->get_history_list(), $query);
    }

    /**
     * @param string $query
     * @param int $direction Ordered_Array::UP or Ordered_Array::DOWN
     * @return void
     */
    protected function move_history_query($query, $direction)
    {
        $this->plugin->arrange_settings_values($this->get_history_list(), $query, $direction);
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
        // 'Nothing found' brings the search history back: it was closed to run the search
        return Starnet_Vod_Movie_List_Screen::make_search_action($this->plugin, $query, TR::t('search__1', $query),
            self::make_show_history_action(safe_get_value($user_input, PARAM_PLAYLIST_ID)));
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * The screen has no folder, it only handles the search history dialogs
     *
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        return array();
    }
}
