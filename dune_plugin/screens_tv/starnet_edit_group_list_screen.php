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
 * Categories of the TV playlist as a dialog, the same as the playlists dialog (Starnet_Edit_Playlists_Screen):
 * the categories are buttons with their icons in their order, a hidden category stays in its place marked by an eye
 * before the icon. OK on a category selects it (the text is yellow) or removes it from the selection;
 * LEFT and RIGHT move the selection, or the focused category without a selection, by one step; green renames the
 * focused category, blue hides the selected categories or shows the hidden ones, CLEAR clears the selection.
 * P+/P- turn the pages, UP/DOWN past the first or the last row of a page turn it too. The popup menu has the
 * protection of the categories and their sorting. Every change is stored at once; the dialog is shown for a caller
 * (PARAM_SOURCE_WINDOW_ID) whose PARAM_END_ACTION is run when the dialog is closed after a change.
 * The screen has no folder of its own, it only handles the dialogs.
 */
class Starnet_Edit_Group_List_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'edit_group_list';

    const PARAM_EDIT_GROUPS = 'edit_groups';
    const PARAM_UNPROTECT_GROUP_IDS = 'unprotect_group_ids';

    const ACTION_SHOW_DIALOG = 'show_edit_groups_dialog';
    const ACTION_TOGGLE_VISIBLE = 'edit_groups_toggle_visible';

    // control name of a category button: prefix and index of the category in the list
    const CONTROL_GROUP = 'grp_item_';

    const GROUPS_PER_PAGE = 10;

    /**
     * @var array caller of the shown dialog: PARAM_SOURCE_WINDOW_ID, PARAM_END_ACTION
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
     * @var string[] ids of the selected categories
     */
    protected $selected_items = array();

    /**
     * @var array|null categories of the dialog in their order: array('id', 'title', 'icon', 'hidden', 'adult');
     * read again for every request
     */
    protected $items;

    ///////////////////////////////////////////////////////////////////////

    /**
     * Action that shows the categories dialog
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

        if (!$this->plugin->is_plugin_inited()) {
            $this->plugin->init_plugin();
        }

        // a new php process (the plugin server was restarted while the dialog stayed on the screen) has no playlist
        if (!$this->plugin->is_channels_loaded() && !$this->plugin->is_channels_load_failed()) {
            $this->plugin->load_channels($plugin_cookies);
        }

        $this->load_dialog_state();
        $this->items = null;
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
            );
            $this->force_parent_reload = false;
            $this->dlg_open = false;
            $this->selected_items = array();
        }

        $items = $this->get_items();
        if (empty($items)) {
            return $this->dlg_open ? $this->make_close_action() : null;
        }

        if (strpos($control_id, self::CONTROL_GROUP) === 0) {
            // OK on a category: it is selected or removed from the selection
            $idx = (int)substr($control_id, strlen(self::CONTROL_GROUP));
            if (!isset($items[$idx])) {
                return null;
            }

            $this->toggle_selected_item($items[$idx]['id']);
            return $this->show_groups_dialog($idx);
        }

        switch ($control_id) {
            case self::ACTION_SHOW_DIALOG:
                return $this->show_groups_dialog(0);

            case GUI_EVENT_KEY_RETURN:
            case GUI_EVENT_KEY_TOP_MENU:
                return $this->make_close_action();

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
                $group_id = $this->get_focused_group_id($user_input);
                return $group_id === null ? null : $this->move_groups($group_id, $control_id === ACTION_ITEM_UP);

            case ACTION_RENAME_GROUP:
                $group_id = $this->get_focused_group_id($user_input);
                return $group_id === null ? null : $this->do_edit_title_dlg($group_id);

            case ACTION_EDIT_TITLE_APPLY:
                $group_id = $this->get_focused_group_id($user_input);
                if ($group_id === null) {
                    return null;
                }

                $this->force_parent_reload = true;
                $this->plugin->set_group_title($group_id,
                    isset($user_input->restore) ? null : safe_get_value($user_input, CONTROL_EDIT_NAME));
                $this->items = null;
                return $this->show_group_dialog($group_id);

            case self::ACTION_TOGGLE_VISIBLE:
                $group_id = $this->get_focused_group_id($user_input);
                return $group_id === null ? null : $this->toggle_visible($group_id);

            case ACTION_ITEMS_CLEAR:
                $this->selected_items = array();
                return $this->show_group_dialog($this->get_focused_group_id($user_input));

            case ACTION_GROUP_PROTECT:
                $group_id = $this->get_focused_group_id($user_input);
                if ($group_id === null) {
                    return null;
                }

                $this->force_parent_reload = true;
                $this->plugin->set_group_adult($this->get_target_groups($group_id), true);
                $this->items = null;
                return $this->show_group_dialog($group_id);

            case ACTION_GROUP_UNPROTECT:
                // removing the protection is gated by the plugin's own adult password,
                // the parental control of the box is not involved
                $group_id = $this->get_focused_group_id($user_input);
                if ($group_id === null) {
                    return null;
                }

                $group_ids = $this->get_target_groups($group_id);
                $adult_password = $this->plugin->get_parameter(PARAM_ADULT_PASSWORD);
                if (!empty($adult_password)) {
                    return $this->do_unprotect_password_dlg($group_id, $group_ids);
                }

                return $this->do_unprotect($group_id, $group_ids);

            case ACTION_GROUP_UNPROTECT_PASS_APPLY:
                $group_ids = json_decode(safe_get_value($user_input, self::PARAM_UNPROTECT_GROUP_IDS, ''));
                if (empty($group_ids)) {
                    return null;
                }

                if ($this->plugin->get_parameter(PARAM_ADULT_PASSWORD) !== safe_get_value($user_input, 'pass')) {
                    return Action_Factory::show_error(false, TR::t('err_bad_pass'));
                }

                return $this->do_unprotect($this->get_focused_group_id($user_input), $group_ids);

            case ACTION_ITEMS_SORT:
            case ACTION_RESET_ITEMS_SORT:
                $this->force_parent_reload = true;
                $this->plugin->sort_groups_order($control_id === ACTION_RESET_ITEMS_SORT);
                $group_id = $this->get_focused_group_id($user_input);
                $this->items = null;
                return $this->show_group_dialog($group_id);

            case GUI_EVENT_KEY_POPUP_MENU:
                $group_id = $this->get_focused_group_id($user_input);
                return $group_id === null ? null : $this->create_popup_menu($group_id);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                // the keys in the actions map of a dialog replace its own navigation: the plugin moves the focus,
                // past the first or the last row of a page it turns the page
                $idx = $this->get_focused_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                $new_idx = $idx + ($control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                if ($new_idx < 0 || $new_idx >= count($items)) {
                    return null;
                }

                return $this->reset_dialog_focus($new_idx);

            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                // the dialog gets the P keys swapped: GUI_EVENT_KEY_P_PLUS comes from the P- key of the remote
                $idx = $this->get_focused_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                $count = count($items);
                $new_page = (int)floor($idx / self::GROUPS_PER_PAGE) + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                if ($new_page < 0 || $new_page >= self::get_pages_count($count)) {
                    // no page before the first or after the last one: the focus goes to the first or the last category
                    $edge_idx = $new_page < 0 ? 0 : $count - 1;
                    return $edge_idx === $idx ? null : $this->reset_dialog_focus($edge_idx);
                }

                // the focus keeps its row, the last category when the last page is shorter
                return $this->reset_dialog_focus(
                    min($new_page * self::GROUPS_PER_PAGE + $idx % self::GROUPS_PER_PAGE, $count - 1));
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    /// the dialog

    /**
     * Shows the dialog with the focus on the category, or rebuilds it if it is on the screen
     *
     * @param int $idx
     * @return array|null
     */
    protected function show_groups_dialog($idx)
    {
        $count = count($this->get_items());
        if ($count === 0) {
            return $this->dlg_open ? $this->make_close_action() : null;
        }

        $idx = max(0, min((int)$idx, $count - 1));
        $page = (int)floor($idx / self::GROUPS_PER_PAGE);
        $sel_ndx = $idx - $page * self::GROUPS_PER_PAGE;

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
            GUI_EVENT_KEY_B_GREEN => ACTION_RENAME_GROUP,
            GUI_EVENT_KEY_D_BLUE => self::ACTION_TOGGLE_VISIBLE,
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
        return Action_Factory::show_dialog($this->get_dialog_defs($page), TR::t('tv_screen_edit_groups'),
            0, false,
            array(
                'initial_sel_ndx' => $sel_ndx,
                'actions' => $actions,
                'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * Shows the dialog with the focus on the category, wherever it is in the list now
     *
     * @param string|null $group_id
     * @return array|null
     */
    protected function show_group_dialog($group_id)
    {
        $idx = $this->get_group_idx($group_id);
        return $this->show_groups_dialog($idx < 0 ? 0 : $idx);
    }

    /**
     * Sets the page of the category again with the focus on it
     *
     * @param int $idx
     * @return array
     */
    protected function reset_dialog_focus($idx)
    {
        $page = (int)floor($idx / self::GROUPS_PER_PAGE);
        return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $idx - $page * self::GROUPS_PER_PAGE);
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
                hd_debug_print("Force parent reload: $source_window action: $end_action", true);
                $post_action = User_Input_Handler_Registry::create_screen_action($source_window, $end_action);
            }
        }

        $this->force_parent_reload = false;
        $this->dlg_open = false;
        $this->selected_items = array();
        return Action_Factory::close_dialog_and_run($post_action);
    }

    /**
     * Buttons of a page of the dialog: the categories of the page with their icons, the hints of the keys below
     *
     * @param int $page
     * @return array
     */
    protected function get_dialog_defs($page)
    {
        $items = $this->get_items();
        $count = count($items);
        $pages = self::get_pages_count($count);
        $page = max(0, min($page, $pages - 1));

        $selected_map = array_flip($this->selected_items);
        $hidden_mark = get_image_path('eye_hide.png');
        $protected_mark = get_image_path('key.png');
        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        foreach (array_slice($items, $page * self::GROUPS_PER_PAGE, self::GROUPS_PER_PAGE, true) as $idx => $item) {
            // the eye of a hidden category, the key of a protected shown one or a gap are in the column before the icon
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_GROUP . $idx,
                Starnet_Vod_Search_Screen::make_button_caption(htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars(get_cached_image($item['icon']), ENT_QUOTES, 'UTF-8'), array(),
                    $item['hidden'] ? $hidden_mark : ($item['adult'] ? $protected_mark : false),
                    isset($selected_map[$item['id']]) ? DEF_LABEL_TEXT_COLOR_YELLOW : null),
                null, Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
        }

        // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
        $missing = 0;
        if ($pages > 1) {
            $missing = self::GROUPS_PER_PAGE - min(self::GROUPS_PER_PAGE, $count - $page * self::GROUPS_PER_PAGE);
        }
        Control_Factory::add_vgap($defs, 20 + $missing * Starnet_Vod_Search_Screen::DLG_ROW_STEP);
        Control_Factory::add_smart_label($defs, Starnet_Vod_Search_Screen::make_key_hints(array(
            array(null, array(get_image_path('arrow_left_btn.png'), get_image_path('arrow_up.png')), null),
            array(null, array(get_image_path('arrow_right_btn.png'), get_image_path('arrow_down.png')), null),
            array(Starnet_Vod_Search_Screen::KEY_ENTER_ICON, null, null),
            array(Starnet_Vod_Search_Screen::KEY_CLEAR_ICON, null, null),
            array(Starnet_Vod_Search_Screen::KEY_GREEN_ICON, get_image_path('edit.png'), null),
            array(Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $hidden_mark, null),
            array(Starnet_Vod_Search_Screen::KEY_POPUP_ICON, null, null),
        ), $page, $pages, 20));

        return $defs;
    }

    /**
     * Popup menu of a category: its protection and the sorting, then the actions of the keys in the order of the keys
     *
     * @param string $group_id
     * @return array
     */
    protected function create_popup_menu($group_id)
    {
        $params = array(PARAM_GROUP_ID => $group_id);
        $items = $this->get_items();
        $hidden = $items[$this->get_group_idx($group_id)]['hidden'];

        $other_items = array();
        $is_adult = $this->plugin->get_group_adult($group_id) !== 0;
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            $is_adult ? ACTION_GROUP_UNPROTECT : ACTION_GROUP_PROTECT,
            TR::t($is_adult ? 'unprotect_category' : 'protect_category'), 'key.png', $params);
        $other_items[] = Control_Factory::menu_separator();
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_ITEMS_SORT, TR::t('sort_groups'), 'sort.png', $params);
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_RESET_ITEMS_SORT, TR::t('reset_groups_sort'), 'brush.png', $params);
        if (!empty($this->selected_items)) {
            $other_items[] = Control_Factory::menu_separator();
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEMS_CLEAR, TR::t('clear_selection'), 'brush.png', $params);
        }

        $key_items = array();
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_RENAME_GROUP, TR::t('rename'), Starnet_Vod_Search_Screen::KEY_GREEN_ICON, $params);
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_TOGGLE_VISIBLE, TR::t($hidden ? 'restore' : 'hide'), Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $params);

        return Action_Factory::show_popup_menu(Control_Factory::compose_popup_menu($other_items, $key_items));
    }

    /**
     * Dialog of the name of the category over the categories dialog
     *
     * @param string $group_id
     * @return array
     */
    protected function do_edit_title_dlg($group_id)
    {
        hd_debug_print(null, true);
        $defs = array();
        $params = array(PARAM_GROUP_ID => $group_id);

        Control_Factory::add_label($defs, TR::t('original'), $group_id);
        Control_Factory::add_text_field($defs, $this, CONTROL_EDIT_NAME, TR::t('name'), $this->plugin->get_group_title($group_id),
            false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_EDIT_TITLE_APPLY, TR::t('ok'), $params);
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 20);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_EDIT_TITLE_APPLY, TR::t('restore'),
            array(PARAM_GROUP_ID => $group_id, 'restore' => true));
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('edit_list_edit_item'));
    }

    /**
     * Password dialog for removing the protection. Uses the adult password
     * of the plugin, the parental control of the box is not involved.
     *
     * @param string $group_id focused category
     * @param string[] $group_ids categories to unprotect
     * @return array
     */
    protected function do_unprotect_password_dlg($group_id, $group_ids)
    {
        hd_debug_print(null, true);

        $defs = array();
        Control_Factory::add_vgap($defs, 20);

        Control_Factory::add_text_field($defs, $this, 'pass', TR::t('setup_pass'), '',
            true, true, false, true, Control_Factory::DLG_CONTROLS_WIDTH, true);

        Control_Factory::add_vgap($defs, 50);

        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_GROUP_UNPROTECT_PASS_APPLY,
            TR::t('ok'), array(PARAM_GROUP_ID => $group_id, self::PARAM_UNPROTECT_GROUP_IDS => json_encode($group_ids)));
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('setup_enter_pass'));
    }

    /**
     * Removes the protection from the categories
     *
     * @param string|null $group_id focused category
     * @param string[] $group_ids
     * @return array|null
     */
    protected function do_unprotect($group_id, $group_ids)
    {
        $this->force_parent_reload = true;
        $this->plugin->set_group_adult($group_ids, false);
        $this->items = null;
        return $this->show_group_dialog($group_id);
    }

    /**
     * LEFT/RIGHT: the selected categories, or the focused one without a selection, are moved by one step
     *
     * @param string $group_id focused category
     * @param bool $up
     * @return array|null
     */
    protected function move_groups($group_id, $up)
    {
        $order = array();
        foreach ($this->get_items() as $item) {
            $order[] = $item['id'];
        }

        $moved = empty($this->selected_items) ? array($group_id) : array_values(array_intersect($order, $this->selected_items));
        if (empty($moved)) {
            return null;
        }

        $top = array_search_id(reset($moved), $order);
        $rest = array_values(array_diff($order, $moved));
        $pos = $up ? $top - 1 : $top + 1;
        if ($pos < 0 || $pos > count($rest)) {
            return null;
        }

        array_splice($rest, $pos, 0, $moved);
        $this->store_order($rest);

        // the focus follows the focused category, the first moved one when the focused one is not moved
        return $this->show_group_dialog(in_array($group_id, $moved, true) ? $group_id : reset($moved));
    }

    /**
     * Stores the order of the dialog. The categories the dialog does not show (the adult ones when they are not
     * shown) keep their places, the dialog categories take the other places in their new order.
     *
     * @param string[] $dialog_order
     * @return void
     */
    protected function store_order($dialog_order)
    {
        $dialog_map = array_flip($dialog_order);
        $next = 0;
        $order = array();
        foreach ($this->plugin->get_groups_ids_by_order() as $id) {
            if (isset($dialog_map[$id])) {
                $order[] = $dialog_order[$next++];
            } else {
                $order[] = $id;
            }
        }

        // a category hidden by an older version has no place in the order: it gets one at the end
        for ($count = count($dialog_order); $next < $count; $next++) {
            $order[] = $dialog_order[$next];
        }

        $this->plugin->store_groups_order_rows($order);
        $this->force_parent_reload = true;
        $this->items = null;
    }

    /**
     * Blue key: the selected categories, or the focused one without a selection, are hidden; if the focused category
     * is hidden, the hidden ones of them are shown. The categories keep their places.
     *
     * @param string $group_id focused category
     * @return array|null
     */
    protected function toggle_visible($group_id)
    {
        $hidden_map = array();
        foreach ($this->get_items() as $item) {
            $hidden_map[$item['id']] = $item['hidden'];
        }

        $show = $hidden_map[$group_id];
        $group_ids = array();
        foreach ($this->get_target_groups($group_id) as $id) {
            if (isset($hidden_map[$id]) && $hidden_map[$id] === $show) {
                $group_ids[] = $id;
            }
        }
        if (empty($group_ids)) {
            return null;
        }

        $this->plugin->set_groups_visible($group_ids, $show);
        $this->force_parent_reload = true;
        $this->items = null;

        return $this->show_group_dialog($group_id);
    }

    /**
     * ENTER adds the category to the selection or removes it
     *
     * @param string $group_id
     * @return void
     */
    protected function toggle_selected_item($group_id)
    {
        $pos = array_search_id($group_id, $this->selected_items);
        if ($pos !== false) {
            array_splice($this->selected_items, $pos, 1);
        } else {
            $this->selected_items[] = $group_id;
        }
    }

    /**
     * Categories an action is applied to: the selection, or the focused one without a selection
     *
     * @param string $group_id
     * @return string[]
     */
    protected function get_target_groups($group_id)
    {
        return empty($this->selected_items) ? array($group_id) : $this->selected_items;
    }

    /**
     * Categories of the dialog in their order, the hidden ones in their places
     *
     * @return array
     */
    protected function get_items()
    {
        if ($this->items !== null) {
            return $this->items;
        }

        $show_adult = $this->plugin->get_bool_setting(PARAM_SHOW_ADULT);
        $this->items = array();
        $ordered = array();
        foreach ($this->plugin->get_groups_by_order($show_adult, true) as $row) {
            $ordered[$row[COLUMN_GROUP_ID]] = true;
            $this->items[] = self::make_item($row, (bool)safe_get_value($row, COLUMN_DISABLED));
        }

        // a category hidden by an older version was removed from the order: it is shown at the end
        foreach ($this->plugin->get_groups(PARAM_GROUP_ORDINARY, PARAM_DISABLED) as $row) {
            if (!isset($ordered[$row[COLUMN_GROUP_ID]]) && ($show_adult || !safe_get_value($row, COLUMN_ADULT))) {
                $this->items[] = self::make_item($row, true);
            }
        }

        // a category that is not in the list any more (protected while the adult ones are not shown) leaves the selection
        $ids = array();
        foreach ($this->items as $item) {
            $ids[] = $item['id'];
        }
        $this->selected_items = array_values(array_intersect($this->selected_items, $ids));

        return $this->items;
    }

    /**
     * @param array $row row of the categories table
     * @param bool $hidden
     * @return array
     */
    private static function make_item($row, $hidden)
    {
        return array(
            'id' => (string)$row[COLUMN_GROUP_ID],
            'title' => (string)$row[COLUMN_TITLE],
            'icon' => safe_get_value($row, COLUMN_ICON, DEFAULT_GROUP_ICON),
            'hidden' => $hidden,
            'adult' => (bool)safe_get_value($row, COLUMN_ADULT),
        );
    }

    /**
     * @param int $count
     * @return int
     */
    private static function get_pages_count($count)
    {
        return max(1, (int)ceil($count / self::GROUPS_PER_PAGE));
    }

    /**
     * @param string|null $group_id
     * @return int -1 if there is no such category
     */
    protected function get_group_idx($group_id)
    {
        if ($group_id === null) {
            return -1;
        }

        foreach ($this->get_items() as $idx => $item) {
            if ($item['id'] === $group_id) {
                return $idx;
            }
        }

        return -1;
    }

    /**
     * Index of the category the action is about: from the popup menu item or a dialog over this one,
     * else the focused button of the dialog
     *
     * @param object $user_input
     * @return int|null
     */
    protected function get_focused_idx($user_input)
    {
        if (isset($user_input->{PARAM_GROUP_ID})) {
            $idx = $this->get_group_idx((string)$user_input->{PARAM_GROUP_ID});
            return $idx < 0 ? null : $idx;
        }

        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_GROUP) !== 0) {
            return null;
        }

        $idx = (int)substr($control_id, strlen(self::CONTROL_GROUP));
        $items = $this->get_items();
        return isset($items[$idx]) ? $idx : null;
    }

    /**
     * @param object $user_input
     * @return string|null
     */
    protected function get_focused_group_id($user_input)
    {
        $idx = $this->get_focused_idx($user_input);
        if ($idx === null) {
            return null;
        }

        $items = $this->get_items();
        return $items[$idx]['id'];
    }

    /**
     * The screen has no folder, it only handles the dialogs
     *
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        return array();
    }
}
