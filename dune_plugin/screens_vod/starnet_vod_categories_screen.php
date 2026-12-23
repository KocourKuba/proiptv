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

require_once 'lib/abstract_preloaded_regular_screen.php';
require_once 'lib/user_input_handler_registry.php';

/**
 * Order and visibility of the categories of a media library as a dialog, the same as the playlists dialog
 * (Starnet_Edit_Playlists_Screen) and the TV categories dialog (Starnet_Edit_Group_List_Screen): the categories of
 * the current category list variant are buttons with their icons, a hidden category stays in its place marked by an
 * eye before the icon. OK on a category selects it (the text is yellow) or removes it from the selection; LEFT and
 * RIGHT move the selection, or the focused category without a selection, by one step; blue hides the selected
 * categories or shows the hidden ones, CLEAR clears the selection. P+/P- turn the pages, UP/DOWN past the first or
 * the last row of a page turn it too. The popup menu shows all categories or restores the order of the server.
 * Every change is stored at once (vod_standard::store_categories_layout()); the dialog is shown for a caller
 * (PARAM_SOURCE_WINDOW_ID) whose PARAM_END_ACTION is run when the dialog is closed after a change: the classic list
 * is updated, the catalog is built and saved as its epfs again. The screen has no folder of its own.
 */
class Starnet_Vod_Categories_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'vod_categories';

    const ACTION_SHOW_DIALOG = 'show_vod_categories_dialog';
    const ACTION_TOGGLE = 'vod_category_toggle';
    const ACTION_SHOW_ALL = 'vod_categories_show_all';
    const ACTION_RESET = 'vod_categories_reset';

    // control name of a category button: prefix and index of the category in the list
    const CONTROL_CATEGORY = 'cat_item_';

    const CATEGORIES_PER_PAGE = 10;

    /**
     * @var array caller of the shown dialog: PARAM_SOURCE_WINDOW_ID, PARAM_END_ACTION, PARAM_PLAYLIST_ID
     */
    protected $dlg_context = array();

    /**
     * @var bool the dialog is on the screen: an action that comes back to it rebuilds it instead of showing a new one
     */
    protected $dlg_open = false;

    /**
     * @var bool the state above was read from the state file: a restarted php_server gets it back from there
     */
    protected $state_loaded = false;

    /**
     * @var array|null categories of the dialog, see vod_standard::get_categories_layout_items()
     */
    protected $items;

    /**
     * @var string[] keys of the selected categories
     */
    protected $selected_items = array();

    ///////////////////////////////////////////////////////////////////////

    /**
     * Action that shows the dialog for the categories of the selected media library
     *
     * @param string $source_window_id screen whose $end_action is run when the dialog is closed after a change
     * @param string $end_action
     * @return array|null
     */
    public static function make_show_dialog_action($source_window_id, $end_action)
    {
        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW_DIALOG, null,
            array(
                PARAM_SOURCE_WINDOW_ID => $source_window_id,
                PARAM_END_ACTION => $end_action,
                PARAM_PLAYLIST_ID => Vod_Context::$selected_playlist_id,
            ));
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

        $this->load_dialog_state();
        $action = $this->do_handle_user_input($user_input);
        $this->save_dialog_state();

        return $action;
    }

    /**
     * The state of the dialog is kept in the temp folder: it outlives a restart of php_server, not a reboot
     *
     * @return string
     */
    protected static function get_dialog_state_path()
    {
        return get_temp_path(static::ID . '_dlg_state.json');
    }

    /**
     * @return void
     */
    protected function load_dialog_state()
    {
        if ($this->state_loaded) {
            return;
        }

        $this->state_loaded = true;
        if (!file_exists(self::get_dialog_state_path())) {
            return;
        }

        $state = parse_json_file(self::get_dialog_state_path());
        if (!is_array($state)) {
            return;
        }

        $this->dlg_context = is_array(safe_get_value($state, 'context')) ? $state['context'] : array();
        $this->dlg_open = (bool)safe_get_value($state, 'open', false);
        $this->force_parent_reload = (bool)safe_get_value($state, 'reload', false);
        $this->selected_items = is_array(safe_get_value($state, 'selected')) ? $state['selected'] : array();
    }

    /**
     * @return void
     */
    protected function save_dialog_state()
    {
        store_to_json_file(self::get_dialog_state_path(), array(
            'context' => $this->dlg_context,
            'open' => $this->dlg_open,
            'reload' => $this->force_parent_reload,
            'selected' => $this->selected_items,
        ));
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function do_handle_user_input(&$user_input)
    {
        $control_id = $user_input->control_id;

        if ($control_id === self::ACTION_SHOW_DIALOG) {
            $this->dlg_context = array(
                PARAM_SOURCE_WINDOW_ID => safe_get_value($user_input, PARAM_SOURCE_WINDOW_ID),
                PARAM_END_ACTION => safe_get_value($user_input, PARAM_END_ACTION),
                PARAM_PLAYLIST_ID => safe_get_value($user_input, PARAM_PLAYLIST_ID),
            );
            $this->force_parent_reload = false;
            $this->dlg_open = false;
            $this->items = null;
            $this->selected_items = array();
        }

        // the dialog belongs to the media library of its caller, a fresh php process selects it again
        if (!$this->plugin->select_vod_playlist(safe_get_value($this->dlg_context, PARAM_PLAYLIST_ID))
            || is_null($this->plugin->vod)) {
            $this->dlg_open = false;
            return Action_Factory::close_dialog_and_run(
                Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available')));
        }

        if ($this->items === null) {
            $this->items = $this->plugin->vod->get_categories_layout_items();
        }

        if (empty($this->items)) {
            $post_action = Action_Factory::show_title_dialog(TR::t('err_load_vod'), Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST));
            if (!$this->dlg_open) {
                return $post_action;
            }

            $this->dlg_open = false;
            return Action_Factory::close_dialog_and_run($post_action);
        }

        if (strpos($control_id, self::CONTROL_CATEGORY) === 0) {
            // OK on a category: it is selected or removed from the selection
            $idx = (int)substr($control_id, strlen(self::CONTROL_CATEGORY));
            if (!isset($this->items[$idx])) {
                return null;
            }

            $this->toggle_selected_item($this->items[$idx]['key']);
            return $this->show_categories_dialog($idx);
        }

        switch ($control_id) {
            case self::ACTION_SHOW_DIALOG:
                return $this->show_categories_dialog(0);

            case GUI_EVENT_KEY_RETURN:
            case GUI_EVENT_KEY_TOP_MENU:
                return $this->make_close_action();

            case self::ACTION_TOGGLE:
                $idx = $this->get_selected_idx($user_input);
                return $idx === null ? null : $this->toggle_category($idx);

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
                $idx = $this->get_selected_idx($user_input);
                return $idx === null ? null : $this->move_categories($idx, $control_id === ACTION_ITEM_UP);

            case ACTION_ITEMS_CLEAR:
                $this->selected_items = array();
                return $this->show_categories_dialog((int)$this->get_selected_idx($user_input));

            case self::ACTION_SHOW_ALL:
                foreach ($this->items as $idx => $item) {
                    $this->items[$idx]['hidden'] = false;
                }
                $this->store_layout();
                return $this->show_categories_dialog((int)$this->get_selected_idx($user_input));

            case self::ACTION_RESET:
                $this->plugin->vod->store_categories_layout(array(), array());
                $this->items = $this->plugin->vod->get_categories_layout_items();
                $this->force_parent_reload = true;
                return $this->show_categories_dialog(0);

            case GUI_EVENT_KEY_POPUP_MENU:
                $idx = $this->get_selected_idx($user_input);
                return $idx === null ? null : $this->create_popup_menu($idx);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                // the keys in the actions map of a dialog replace its own navigation: the plugin moves the focus,
                // past the first or the last row of a page it turns the page
                $idx = $this->get_selected_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                $new_idx = $idx + ($control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                if ($new_idx < 0 || $new_idx >= count($this->items)) {
                    return null;
                }

                return $this->reset_dialog_focus($new_idx);

            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                // the dialog gets the P keys swapped: GUI_EVENT_KEY_P_PLUS comes from the P- key of the remote
                $idx = $this->get_selected_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                $count = count($this->items);
                $new_page = (int)floor($idx / self::CATEGORIES_PER_PAGE) + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                if ($new_page < 0 || $new_page >= self::get_pages_count($count)) {
                    // no page before the first or after the last one: the focus goes to the first or the last category
                    $edge_idx = $new_page < 0 ? 0 : $count - 1;
                    return $edge_idx === $idx ? null : $this->reset_dialog_focus($edge_idx);
                }

                // the focus keeps its row, the last category when the last page is shorter
                return $this->reset_dialog_focus(
                    min($new_page * self::CATEGORIES_PER_PAGE + $idx % self::CATEGORIES_PER_PAGE, $count - 1));
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    /// the dialog

    /**
     * Shows the dialog with the focus on the category, or rebuilds it if it is on the screen
     *
     * @param int $idx
     * @return array
     */
    protected function show_categories_dialog($idx)
    {
        $idx = max(0, min((int)$idx, count($this->items) - 1));
        $page = (int)floor($idx / self::CATEGORIES_PER_PAGE);
        $sel_ndx = $idx - $page * self::CATEGORIES_PER_PAGE;

        if ($this->dlg_open) {
            return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $sel_ndx);
        }

        $this->dlg_open = true;
        $keys = array(
            GUI_EVENT_KEY_RETURN => GUI_EVENT_KEY_RETURN,
            GUI_EVENT_KEY_TOP_MENU => GUI_EVENT_KEY_TOP_MENU,
            GUI_EVENT_KEY_POPUP_MENU => GUI_EVENT_KEY_POPUP_MENU,
            GUI_EVENT_KEY_CLEAR => ACTION_ITEMS_CLEAR,
            GUI_EVENT_KEY_LEFT => ACTION_ITEM_UP,
            GUI_EVENT_KEY_RIGHT => ACTION_ITEM_DOWN,
            GUI_EVENT_KEY_D_BLUE => self::ACTION_TOGGLE,
            GUI_EVENT_KEY_UP => GUI_EVENT_KEY_UP,
            GUI_EVENT_KEY_DOWN => GUI_EVENT_KEY_DOWN,
            GUI_EVENT_KEY_P_PLUS => GUI_EVENT_KEY_P_PLUS,
            GUI_EVENT_KEY_P_MINUS => GUI_EVENT_KEY_P_MINUS,
        );
        $actions = array();
        foreach ($keys as $key => $action_id) {
            $actions[$key] = User_Input_Handler_Registry::create_action($this, $action_id);
        }

        // the dialog is not closed by RETURN itself: the plugin closes it and updates the caller after a change
        return Action_Factory::show_dialog($this->get_dialog_defs($page), TR::t('vod_categories_edit'),
            0, false,
            array(
                'initial_sel_ndx' => $sel_ndx,
                'actions' => $actions,
                'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * Sets the page of the category again with the focus on it
     *
     * @param int $idx
     * @return array
     */
    protected function reset_dialog_focus($idx)
    {
        $page = (int)floor($idx / self::CATEGORIES_PER_PAGE);
        return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $idx - $page * self::CATEGORIES_PER_PAGE);
    }

    /**
     * Closes the dialog; the caller is updated when the categories were changed
     *
     * @return array
     */
    protected function make_close_action()
    {
        $post_action = null;
        if ($this->force_parent_reload) {
            $source_window = safe_get_value($this->dlg_context, PARAM_SOURCE_WINDOW_ID);
            $end_action = safe_get_value($this->dlg_context, PARAM_END_ACTION);
            if (!empty($source_window) && !empty($end_action)) {
                hd_debug_print("Categories changed, update: $source_window action: $end_action", true);
                $post_action = User_Input_Handler_Registry::create_screen_action($source_window, $end_action);
            }
        }

        $this->force_parent_reload = false;
        $this->dlg_open = false;
        $this->items = null;
        $this->selected_items = array();
        return Action_Factory::close_dialog_and_run($post_action);
    }

    /**
     * Blue key: the selected categories, or the focused one without a selection, are hidden; if the focused category
     * is hidden, the hidden ones of them are shown. The categories keep their places.
     *
     * @param int $idx focused category
     * @return array|null
     */
    protected function toggle_category($idx)
    {
        if (!isset($this->items[$idx])) {
            return null;
        }

        $show = $this->items[$idx]['hidden'];
        $targets = empty($this->selected_items) ? array($this->items[$idx]['key']) : $this->selected_items;
        $targets_map = array_flip($targets);
        $changed = false;
        foreach ($this->items as $i => $item) {
            if (isset($targets_map[$item['key']]) && $item['hidden'] === $show) {
                $this->items[$i]['hidden'] = !$show;
                $changed = true;
            }
        }
        if (!$changed) {
            return null;
        }

        $this->store_layout();
        return $this->show_categories_dialog($idx);
    }

    /**
     * LEFT/RIGHT: the selected categories, or the focused one without a selection, are moved by one step
     *
     * @param int $idx focused category
     * @param bool $up
     * @return array|null
     */
    protected function move_categories($idx, $up)
    {
        $focused = $this->items[$idx]['key'];
        $selected_map = array_flip($this->selected_items);
        $moved = array();
        $rest = array();
        $top = null;
        foreach ($this->items as $i => $item) {
            if (empty($selected_map) ? $i === $idx : isset($selected_map[$item['key']])) {
                if ($top === null) {
                    $top = $i;
                }
                $moved[] = $item;
            } else {
                $rest[] = $item;
            }
        }
        if (empty($moved)) {
            return null;
        }

        $pos = $up ? $top - 1 : $top + 1;
        if ($pos < 0 || $pos > count($rest)) {
            return null;
        }

        array_splice($rest, $pos, 0, $moved);
        $this->items = $rest;
        $this->store_layout();

        // the focus follows the focused category, the first moved one when the focused one is not moved
        $focus_key = isset($selected_map[$focused]) || empty($selected_map) ? $focused : $moved[0]['key'];
        foreach ($this->items as $i => $item) {
            if ($item['key'] === $focus_key) {
                return $this->show_categories_dialog($i);
            }
        }

        return $this->show_categories_dialog(0);
    }

    /**
     * ENTER adds the category to the selection or removes it
     *
     * @param string $key
     * @return void
     */
    protected function toggle_selected_item($key)
    {
        $pos = array_search_id($key, $this->selected_items);
        if ($pos !== false) {
            array_splice($this->selected_items, $pos, 1);
        } else {
            $this->selected_items[] = $key;
        }
    }

    /**
     * Stores the order and the hidden categories of the dialog
     *
     * @return void
     */
    protected function store_layout()
    {
        $order = array();
        $hidden = array();
        foreach ($this->items as $item) {
            $order[] = $item['key'];
            if ($item['hidden']) {
                $hidden[] = $item['key'];
            }
        }

        $this->plugin->vod->store_categories_layout($order, $hidden);
        $this->force_parent_reload = true;
    }

    /**
     * Buttons of a page of the dialog: the categories of the page with their icons, the eye before a hidden one,
     * the hints of the keys below
     *
     * @param int $page
     * @return array
     */
    protected function get_dialog_defs($page)
    {
        $count = count($this->items);
        $pages = self::get_pages_count($count);
        $page = max(0, min($page, $pages - 1));

        $selected_map = array_flip($this->selected_items);
        $hidden_mark = get_image_path('eye_hide.png');
        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        foreach (array_slice($this->items, $page * self::CATEGORIES_PER_PAGE, self::CATEGORIES_PER_PAGE, true) as $idx => $item) {
            // the eye of a hidden category and the gap of a shown one are in the column before the icon
            $icon = safe_get_value($item, 'icon');
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_CATEGORY . $idx,
                Starnet_Vod_Search_Screen::make_button_caption(htmlspecialchars($item['caption'], ENT_QUOTES, 'UTF-8'),
                    empty($icon) ? null : htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'), array(),
                    $item['hidden'] ? $hidden_mark : false,
                    isset($selected_map[$item['key']]) ? DEF_LABEL_TEXT_COLOR_YELLOW : null),
                null, Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
        }

        // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
        $missing = 0;
        if ($pages > 1) {
            $missing = self::CATEGORIES_PER_PAGE - min(self::CATEGORIES_PER_PAGE, $count - $page * self::CATEGORIES_PER_PAGE);
        }
        Control_Factory::add_vgap($defs, 20 + $missing * Starnet_Vod_Search_Screen::DLG_ROW_STEP);
        Control_Factory::add_smart_label($defs, Starnet_Vod_Search_Screen::make_key_hints(array(
            array(null, array(get_image_path('arrow_left_btn.png'), get_image_path('arrow_up.png')), null),
            array(null, array(get_image_path('arrow_right_btn.png'), get_image_path('arrow_down.png')), null),
            array(Starnet_Vod_Search_Screen::KEY_ENTER_ICON, null, null),
            array(Starnet_Vod_Search_Screen::KEY_CLEAR_ICON, null, null),
            array(Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $hidden_mark, null),
            array(Starnet_Vod_Search_Screen::KEY_POPUP_ICON, null, null),
        ), $page, $pages, 20));

        return $defs;
    }

    /**
     * Popup menu of a category: show all, restore the order of the server, clear the selection, then the action of
     * the blue key
     *
     * @param int $idx
     * @return array
     */
    protected function create_popup_menu($idx)
    {
        $params = array(LIST_IDX => $idx);
        $hidden = $this->items[$idx]['hidden'];
        $other_items = array();
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this, self::ACTION_SHOW_ALL,
            TR::t('vod_categories_show_all'), 'eye_show.png', $params);
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this, self::ACTION_RESET,
            TR::t('vod_categories_reset'), 'brush.png');
        if (!empty($this->selected_items)) {
            $other_items[] = Control_Factory::menu_separator();
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEMS_CLEAR,
                TR::t('clear_selection'), 'brush.png', $params);
        }

        $key_items = array();
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this, self::ACTION_TOGGLE,
            TR::t($hidden ? 'restore' : 'hide'), Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $params);

        return Action_Factory::show_popup_menu(Control_Factory::compose_popup_menu($other_items, $key_items));
    }

    /**
     * @param int $count
     * @return int
     */
    private static function get_pages_count($count)
    {
        return max(1, (int)ceil($count / self::CATEGORIES_PER_PAGE));
    }

    /**
     * Index of the category the action is about: from the popup menu item or the focused button of the dialog
     *
     * @param object $user_input
     * @return int|null
     */
    protected function get_selected_idx($user_input)
    {
        if (isset($user_input->{LIST_IDX})) {
            $idx = (int)$user_input->{LIST_IDX};
        } else {
            $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
            if (strpos($control_id, self::CONTROL_CATEGORY) !== 0) {
                return null;
            }
            $idx = (int)substr($control_id, strlen(self::CONTROL_CATEGORY));
        }

        return isset($this->items[$idx]) ? $idx : null;
    }

    /**
     * The screen has no folder, it only handles the dialog
     *
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        return array();
    }
}
