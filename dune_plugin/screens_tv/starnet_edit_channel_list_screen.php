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
 * Channels of a TV category as a dialog, the same as the categories dialog (Starnet_Edit_Group_List_Screen):
 * the channels are buttons in their order, without the picons, a hidden channel stays in its place marked by an eye
 * before the title, a protected shown one by a key. OK on a channel selects it (the text is yellow) or removes it
 * from the selection; LEFT and RIGHT move the selection, or the focused channel without a selection, by one step or
 * by a page, RED switches the step; green renames the focused channel, blue hides the selected channels or shows the
 * hidden ones, CLEAR clears the selection, PLAY plays the focused channel. P+/P- turn the pages, UP/DOWN past the
 * first or the last row of a page turn it too. The popup menu has the protection, the sorting, the url of the
 * channel and the hiding of the channels by a mask. The channels of 'all channels' have no own order: there they
 * are not moved and not sorted. Every change is stored at once; the dialog is shown for a caller
 * (PARAM_SOURCE_WINDOW_ID) whose PARAM_END_ACTION is run when the dialog is closed after a change.
 * The screen has no folder of its own, it only handles the dialogs.
 */
class Starnet_Edit_Channel_List_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'edit_channel_list';

    const PARAM_EDIT_CHANNELS = 'edit_channels';
    const PARAM_UNPROTECT_CHANNEL_IDS = 'unprotect_channel_ids';

    const ACTION_SHOW_DIALOG = 'show_edit_channels_dialog';
    const ACTION_REOPEN_DIALOG = 'reopen_edit_channels_dialog';
    const ACTION_TOGGLE_VISIBLE = 'edit_channels_toggle_visible';
    const ACTION_CUSTOM_DELETE = 'custom_delete';
    const ACTION_CUSTOM_STRING_DLG_APPLY = 'apply_custom_string_dlg';
    const ACTION_SHOW_CHANNEL_URL = 'show_channel_url';

    const KEY_RED_ICON = 'gui_skin://special_icons/controls_button_red.aai';

    // control name of a channel button: prefix and index of the channel in the list
    const CONTROL_CHANNEL = 'ch_item_';

    const CHANNELS_PER_PAGE = 10;
    // the channel titles are longer than the category ones and the hints have the step of moving too
    const BUTTON_WIDTH = 1350;

    // step of LEFT/RIGHT
    const MOVE_STEP = 0;
    const MOVE_PAGE = 1;

    /**
     * @var array caller of the shown dialog: PARAM_SOURCE_WINDOW_ID, PARAM_END_ACTION, PARAM_GROUP_ID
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
     * @var string[] ids of the selected channels
     */
    protected $selected_items = array();

    /**
     * @var int self::MOVE_STEP or self::MOVE_PAGE
     */
    protected $move_mode = self::MOVE_STEP;

    /**
     * @var array|null channels of the dialog in their order: array('id', 'group_id', 'title', 'hidden', 'adult');
     * kept between the keys (turning the pages of a big list does not read it again), read again when the dialog is
     * shown and after every change; a restarted php_server reads it at its first request
     */
    protected $items;

    ///////////////////////////////////////////////////////////////////////

    /**
     * Action that shows the channels dialog
     *
     * @param string $source_window_id screen whose $end_action is run when the dialog is closed after a change
     * @param string $group_id category of the channels, TV_ALL_CHANNELS_GROUP_ID - all channels
     * @param string $end_action
     * @return array|null
     */
    public static function make_show_dialog_action($source_window_id, $group_id, $end_action)
    {
        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW_DIALOG, null,
            array(
                PARAM_SOURCE_WINDOW_ID => $source_window_id,
                PARAM_END_ACTION => $end_action,
                PARAM_GROUP_ID => $group_id,
            ));
    }

    /**
     * Marker of a channel played from the dialog (its id). It is armed when the playback stops and taken by the timer
     * of the folder screen: a dialog shown from GUI_EVENT_PLAYBACK_STOP itself belongs to the player (tv_play from it
     * is ignored) and the reload of the folder after the stop would drop it
     *
     * @param bool $armed
     * @return string
     */
    protected static function get_reopen_marker_path($armed = false)
    {
        return get_temp_path(static::ID . ($armed ? '_reopen_armed' : '_reopen'));
    }

    /**
     * @return void
     */
    protected static function clear_reopen_markers()
    {
        safe_unlink(self::get_reopen_marker_path());
        safe_unlink(self::get_reopen_marker_path(true));
    }

    /**
     * GUI_EVENT_PLAYBACK_STOP of the TV player: a channel played from the dialog brings the dialog back
     * (not when the box goes off)
     *
     * @param bool $power_off
     * @return void
     */
    public static function arm_reopen($power_off)
    {
        if (!file_exists(self::get_reopen_marker_path())) {
            return;
        }

        if ($power_off) {
            self::clear_reopen_markers();
        } else {
            rename(self::get_reopen_marker_path(), self::get_reopen_marker_path(true));
        }
    }

    /**
     * GUI_EVENT_TIMER of a TV folder screen: the action that shows the dialog again with the focus on the channel
     * played from it, null if there is none or something is still played
     *
     * @return array|null
     */
    public static function take_reopen_action()
    {
        if (!file_exists(self::get_reopen_marker_path(true)) || !is_player_navigator()) {
            return null;
        }

        $channel_id = file_get_contents(self::get_reopen_marker_path(true));
        self::clear_reopen_markers();

        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_REOPEN_DIALOG, null,
            array(PARAM_CHANNEL_ID => $channel_id));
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
        $action = $this->do_handle_user_input($user_input, $plugin_cookies);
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
        $this->move_mode = (int)safe_get_value($state, 'move_mode', self::MOVE_STEP);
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
            'move_mode' => $this->move_mode,
        ));
    }

    /**
     * @return string|null category of the dialog
     */
    protected function get_group_id()
    {
        return safe_get_value($this->dlg_context, PARAM_GROUP_ID);
    }

    /**
     * The channels of 'all channels' have no own order
     *
     * @return bool
     */
    protected function is_ordered()
    {
        return $this->get_group_id() !== TV_ALL_CHANNELS_GROUP_ID;
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function do_handle_user_input(&$user_input, &$plugin_cookies)
    {
        $control_id = $user_input->control_id;

        if ($control_id === self::ACTION_SHOW_DIALOG) {
            $this->dlg_context = array(
                PARAM_SOURCE_WINDOW_ID => safe_get_value($user_input, PARAM_SOURCE_WINDOW_ID),
                PARAM_END_ACTION => safe_get_value($user_input, PARAM_END_ACTION),
                PARAM_GROUP_ID => safe_get_value($user_input, PARAM_GROUP_ID),
            );
            $this->force_parent_reload = false;
            $this->dlg_open = false;
            $this->selected_items = array();
            $this->move_mode = self::MOVE_STEP;
            $this->items = null;
            self::clear_reopen_markers();
        }

        if ($control_id === self::ACTION_REOPEN_DIALOG) {
            // back from the playback started by PLAY: the same category, selection and step, the list read again
            $this->dlg_open = false;
            $this->items = null;
            return $this->get_group_id() === null ? null
                : $this->show_channel_dialog((string)safe_get_value($user_input, PARAM_CHANNEL_ID));
        }

        $items = $this->get_items();
        if (empty($items)) {
            return $this->dlg_open ? $this->make_close_action() : null;
        }

        if (strpos($control_id, self::CONTROL_CHANNEL) === 0) {
            // OK on a channel: it is selected or removed from the selection
            $idx = (int)substr($control_id, strlen(self::CONTROL_CHANNEL));
            if (!isset($items[$idx])) {
                return null;
            }

            $this->toggle_selected_item($items[$idx]['id']);
            return $this->show_channels_dialog($idx);
        }

        switch ($control_id) {
            case self::ACTION_SHOW_DIALOG:
                return $this->show_channels_dialog(0);

            case GUI_EVENT_KEY_RETURN:
            case GUI_EVENT_KEY_TOP_MENU:
                return $this->make_close_action();

            case ACTION_ITEM_TOGGLE_MOVE:
                if (!$this->is_ordered()) {
                    return null;
                }

                $this->move_mode = $this->move_mode === self::MOVE_STEP ? self::MOVE_PAGE : self::MOVE_STEP;
                return $this->show_channel_dialog($this->get_focused_channel_id($user_input));

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
                $channel_id = $this->get_focused_channel_id($user_input);
                if ($channel_id === null || !$this->is_ordered()) {
                    return null;
                }

                return $this->move_channels($channel_id, $control_id === ACTION_ITEM_UP);

            case ACTION_PLAY_ITEM:
                $idx = $this->get_focused_idx($user_input);
                if ($idx === null || $items[$idx]['hidden']) {
                    return null;
                }

                return $this->play_channel($items[$idx], $plugin_cookies);

            case ACTION_RENAME_CHANNEL:
                $channel_id = $this->get_focused_channel_id($user_input);
                return $channel_id === null ? null : $this->do_edit_title_dlg($channel_id);

            case ACTION_EDIT_TITLE_APPLY:
                $channel_id = $this->get_focused_channel_id($user_input);
                if ($channel_id === null) {
                    return null;
                }

                $this->force_parent_reload = true;
                $this->plugin->set_channel_title($channel_id,
                    isset($user_input->restore) ? null : safe_get_value($user_input, CONTROL_EDIT_NAME));
                $this->items = null;
                return $this->show_channel_dialog($channel_id);

            case self::ACTION_SHOW_CHANNEL_URL:
                $channel_id = $this->get_focused_channel_id($user_input);
                return $channel_id === null ? null : $this->do_show_channel_url_dlg($channel_id);

            case self::ACTION_TOGGLE_VISIBLE:
                $channel_id = $this->get_focused_channel_id($user_input);
                return $channel_id === null ? null : $this->toggle_visible($channel_id);

            case ACTION_ITEMS_CLEAR:
                $this->selected_items = array();
                return $this->show_channel_dialog($this->get_focused_channel_id($user_input));

            case ACTION_CHANNEL_PROTECT:
                $channel_id = $this->get_focused_channel_id($user_input);
                if ($channel_id === null) {
                    return null;
                }

                $this->force_parent_reload = true;
                $this->plugin->set_channel_adult($this->get_target_channels($channel_id), true);
                $this->items = null;
                return $this->show_channel_dialog($channel_id);

            case ACTION_CHANNEL_UNPROTECT:
                // removing the protection is gated by the plugin's own adult password,
                // the parental control of the box is not involved
                $channel_id = $this->get_focused_channel_id($user_input);
                if ($channel_id === null) {
                    return null;
                }

                $channel_ids = $this->get_target_channels($channel_id);
                $adult_password = $this->plugin->get_parameter(PARAM_ADULT_PASSWORD);
                if (!empty($adult_password)) {
                    return $this->do_unprotect_password_dlg($channel_id, $channel_ids);
                }

                return $this->do_unprotect($channel_id, $channel_ids);

            case ACTION_CHANNEL_UNPROTECT_PASS_APPLY:
                $channel_ids = json_decode(safe_get_value($user_input, self::PARAM_UNPROTECT_CHANNEL_IDS, ''));
                if (empty($channel_ids)) {
                    return null;
                }

                if ($this->plugin->get_parameter(PARAM_ADULT_PASSWORD) !== safe_get_value($user_input, 'pass')) {
                    return Action_Factory::show_error(false, TR::t('err_bad_pass'));
                }

                return $this->do_unprotect($this->get_focused_channel_id($user_input), $channel_ids);

            case ACTION_ITEMS_SORT:
            case ACTION_RESET_ITEMS_SORT:
                if (!$this->is_ordered()) {
                    return null;
                }

                $this->force_parent_reload = true;
                $this->plugin->sort_channels_order($this->get_group_id(), $control_id === ACTION_RESET_ITEMS_SORT);
                $channel_id = $this->get_focused_channel_id($user_input);
                $this->items = null;
                return $this->show_channel_dialog($channel_id);

            case ACTION_ITEM_DELETE_CHANNELS:
                return $this->create_hide_menu($this->get_focused_channel_id($user_input));

            case ACTION_ITEM_DELETE_BY_STRING:
                $channel_id = $this->get_focused_channel_id($user_input);
                $hide = safe_get_value($user_input, 'hide');
                if ($hide === 'custom_string') {
                    return $this->do_custom_string_dlg($channel_id);
                }

                if ($hide === 'hide_sd') {
                    $changed = $this->plugin->hide_sd_channels($this->get_group_id());
                } else {
                    $changed = $this->plugin->hide_channels_by_mask($hide, $this->get_group_id());
                }
                $this->force_parent_reload = ($changed !== 0) || $this->force_parent_reload;
                $this->items = null;
                return $this->show_channel_dialog($channel_id);

            case self::ACTION_CUSTOM_STRING_DLG_APPLY:
                $custom_string = safe_get_value($user_input, self::ACTION_CUSTOM_DELETE);
                if (!empty($custom_string)) {
                    $this->plugin->set_parameter(PARAM_CUSTOM_DELETE_STRING, $custom_string);
                    $changed = $this->plugin->hide_channels_by_mask($custom_string, $this->get_group_id(), false);
                    $this->force_parent_reload = ($changed !== 0) || $this->force_parent_reload;
                    $this->items = null;
                }
                return $this->show_channel_dialog($this->get_focused_channel_id($user_input));

            case GUI_EVENT_KEY_POPUP_MENU:
                $channel_id = $this->get_focused_channel_id($user_input);
                return $channel_id === null ? null : $this->create_popup_menu($channel_id);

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
                $new_page = (int)floor($idx / self::CHANNELS_PER_PAGE) + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                if ($new_page < 0 || $new_page >= self::get_pages_count($count)) {
                    // no page before the first or after the last one: the focus goes to the first or the last channel
                    $edge_idx = $new_page < 0 ? 0 : $count - 1;
                    return $edge_idx === $idx ? null : $this->reset_dialog_focus($edge_idx);
                }

                // the focus keeps its row, the last channel when the last page is shorter
                return $this->reset_dialog_focus(
                    min($new_page * self::CHANNELS_PER_PAGE + $idx % self::CHANNELS_PER_PAGE, $count - 1));
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    /// the dialog

    /**
     * Shows the dialog with the focus on the channel, or rebuilds it if it is on the screen
     *
     * @param int $idx
     * @return array|null
     */
    protected function show_channels_dialog($idx)
    {
        $count = count($this->get_items());
        if ($count === 0) {
            return $this->dlg_open ? $this->make_close_action() : null;
        }

        $idx = max(0, min((int)$idx, $count - 1));
        $page = (int)floor($idx / self::CHANNELS_PER_PAGE);
        $sel_ndx = $idx - $page * self::CHANNELS_PER_PAGE;

        if ($this->dlg_open) {
            return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $sel_ndx);
        }

        $this->dlg_open = true;
        $keys = array(
            GUI_EVENT_KEY_RETURN => GUI_EVENT_KEY_RETURN,
            GUI_EVENT_KEY_TOP_MENU => GUI_EVENT_KEY_TOP_MENU,
            GUI_EVENT_KEY_POPUP_MENU => GUI_EVENT_KEY_POPUP_MENU,
            GUI_EVENT_KEY_CLEAR => ACTION_ITEMS_CLEAR,
            GUI_EVENT_KEY_PLAY => ACTION_PLAY_ITEM,
            GUI_EVENT_KEY_B_GREEN => ACTION_RENAME_CHANNEL,
            GUI_EVENT_KEY_D_BLUE => self::ACTION_TOGGLE_VISIBLE,
            GUI_EVENT_KEY_UP => GUI_EVENT_KEY_UP,
            GUI_EVENT_KEY_DOWN => GUI_EVENT_KEY_DOWN,
            GUI_EVENT_KEY_P_PLUS => GUI_EVENT_KEY_P_PLUS,
            GUI_EVENT_KEY_P_MINUS => GUI_EVENT_KEY_P_MINUS,
        );
        if ($this->is_ordered()) {
            $keys[GUI_EVENT_KEY_LEFT] = ACTION_ITEM_UP;
            $keys[GUI_EVENT_KEY_RIGHT] = ACTION_ITEM_DOWN;
            $keys[GUI_EVENT_KEY_A_RED] = ACTION_ITEM_TOGGLE_MOVE;
        }

        $actions = array();
        foreach ($keys as $key => $action_id) {
            $actions[$key] = User_Input_Handler_Registry::create_action($this, $action_id);
        }

        // the dialog is not closed by RETURN itself: the plugin closes it and updates the caller after a change
        return Action_Factory::show_dialog($this->get_dialog_defs($page), $this->get_dialog_title(),
            0, false,
            array(
                'initial_sel_ndx' => $sel_ndx,
                'actions' => $actions,
                'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * 'Edit channels: <category>'
     *
     * @return string
     */
    protected function get_dialog_title()
    {
        $group_id = $this->get_group_id();
        $title = $group_id === TV_ALL_CHANNELS_GROUP_ID
            ? TR::load('plugin_all_channels') : $this->plugin->get_group_title($group_id);

        return TR::load('tv_screen_edit_channels') . (empty($title) ? '' : ": $title");
    }

    /**
     * Shows the dialog with the focus on the channel, wherever it is in the list now
     *
     * @param string|null $channel_id
     * @return array|null
     */
    protected function show_channel_dialog($channel_id)
    {
        $idx = $this->get_channel_idx($channel_id);
        return $this->show_channels_dialog($idx < 0 ? 0 : $idx);
    }

    /**
     * Sets the page of the channel again with the focus on it
     *
     * @param int $idx
     * @return array
     */
    protected function reset_dialog_focus($idx)
    {
        $page = (int)floor($idx / self::CHANNELS_PER_PAGE);
        return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $idx - $page * self::CHANNELS_PER_PAGE);
    }

    /**
     * Closes the dialog; the caller is updated when the channels were changed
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
     * PLAY: the firmware does not start the player over a dialog, so the dialog is closed first; after a change
     * the folders are invalidated before the playback, as the caller would do it. The dialog is shown again when
     * the playback is stopped
     *
     * @param array $item
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function play_channel($item, &$plugin_cookies)
    {
        try {
            $play_action = $this->plugin->tv_player_exec(
                MediaURL::make(array(PARAM_CHANNEL_ID => $item['id'], PARAM_GROUP_ID => $item['group_id'])));
        } catch (Exception $ex) {
            hd_debug_print("Channel can't be played");
            print_backtrace_exception($ex);
            return Action_Factory::show_title_dialog(TR::t('err_channel_cant_start'), TR::t('warn_msg2__1', $ex->getMessage()));
        }

        if ($play_action === null) {
            // the external player is started already
            return null;
        }

        Starnet_Epfs_Handler::update_epfs_file($plugin_cookies);
        $post_action = $this->force_parent_reload
            ? Action_Factory::invalidate_all_folders($plugin_cookies, null, $play_action) : $play_action;

        // the dialog comes back when the playback is stopped (see get_reopen_marker_path()),
        // with the category, the selection and the step it had
        self::clear_reopen_markers();
        file_put_contents(self::get_reopen_marker_path(), $item['id']);
        $this->force_parent_reload = false;
        $this->dlg_open = false;
        return Action_Factory::close_dialog_and_run($post_action);
    }

    /**
     * Buttons of a page of the dialog: the channels of the page with their icons, the hints of the keys below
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
        foreach (array_slice($items, $page * self::CHANNELS_PER_PAGE, self::CHANNELS_PER_PAGE, true) as $idx => $item) {
            // no picons: the firmware draws the dialog only when all its icons are loaded, remote picons (an http
            // address redirected to https costs ~0.3 s each) held every page for seconds.
            // The eye of a hidden channel, the key of a protected shown one or a gap are in the column before the title
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_CHANNEL . $idx,
                Starnet_Vod_Search_Screen::make_button_caption(htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'),
                    null, array(),
                    $item['hidden'] ? $hidden_mark : ($item['adult'] ? $protected_mark : false),
                    isset($selected_map[$item['id']]) ? DEF_LABEL_TEXT_COLOR_YELLOW : null),
                null, self::BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
        }

        // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
        $missing = 0;
        if ($pages > 1) {
            $missing = self::CHANNELS_PER_PAGE - min(self::CHANNELS_PER_PAGE, $count - $page * self::CHANNELS_PER_PAGE);
        }

        $hints = array();
        if ($this->is_ordered()) {
            $hints[] = array(null, array(get_image_path('arrow_left_btn.png'), get_image_path('arrow_up.png')), null);
            $hints[] = array(null, array(get_image_path('arrow_right_btn.png'), get_image_path('arrow_down.png')), null);
        }
        $hints[] = array(Starnet_Vod_Search_Screen::KEY_ENTER_ICON, null, null);
        $hints[] = array(Starnet_Vod_Search_Screen::KEY_CLEAR_ICON, null, null);
        if ($this->is_ordered()) {
            // the red key shows the current step of moving
            $hints[] = array(self::KEY_RED_ICON, null, $this->move_mode === self::MOVE_PAGE ? 'move_page' : 'move_step');
        }
        $hints[] = array(Starnet_Vod_Search_Screen::KEY_GREEN_ICON, get_image_path('edit.png'), null);
        $hints[] = array(Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $hidden_mark, null);
        $hints[] = array(Starnet_Vod_Search_Screen::KEY_POPUP_ICON, null, null);

        Control_Factory::add_vgap($defs, 20 + $missing * Starnet_Vod_Search_Screen::DLG_ROW_STEP);
        Control_Factory::add_smart_label($defs, Starnet_Vod_Search_Screen::make_key_hints($hints, $page, $pages, 20));

        return $defs;
    }

    /**
     * Popup menu of a channel: playing, the protection, the sorting, the url and the hiding by a mask,
     * then the actions of the keys in the order of the keys
     *
     * @param string $channel_id
     * @return array
     */
    protected function create_popup_menu($channel_id)
    {
        $params = array(PARAM_CHANNEL_ID => $channel_id);
        $items = $this->get_items();
        $hidden = $items[$this->get_channel_idx($channel_id)]['hidden'];

        $other_items = array();
        if (!$hidden) {
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_PLAY_ITEM, TR::t('play_channel'), 'play.png', $params);
            $other_items[] = Control_Factory::menu_separator();
        }

        $is_adult = $this->plugin->get_channel_adult($channel_id) !== 0;
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            $is_adult ? ACTION_CHANNEL_UNPROTECT : ACTION_CHANNEL_PROTECT,
            TR::t($is_adult ? 'unprotect_channel' : 'protect_channel'), 'key.png', $params);
        $other_items[] = Control_Factory::menu_separator();

        if ($this->is_ordered()) {
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEMS_SORT, TR::t('sort_channels'), 'sort.png', $params);
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_RESET_ITEMS_SORT, TR::t('reset_channels_sort'), 'brush.png', $params);
            $other_items[] = Control_Factory::menu_separator();
        }

        if (!empty($this->selected_items)) {
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEMS_CLEAR, TR::t('clear_selection'), 'brush.png', $params);
            $other_items[] = Control_Factory::menu_separator();
        }

        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_SHOW_CHANNEL_URL, TR::t('show_channel_url'), 'info.png', $params);
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_ITEM_DELETE_CHANNELS, TR::t('tv_screen_hide_group_channels'), 'remove.png', $params);

        $key_items = array();
        if ($this->is_ordered()) {
            $key_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_TOGGLE_MOVE,
                TR::t($this->move_mode === self::MOVE_PAGE ? 'move_step' : 'move_page'), self::KEY_RED_ICON, $params);
        }
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_RENAME_CHANNEL, TR::t('rename'), Starnet_Vod_Search_Screen::KEY_GREEN_ICON, $params);
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_TOGGLE_VISIBLE, TR::t($hidden ? 'restore' : 'hide'), Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $params);

        return Action_Factory::show_popup_menu(Control_Factory::compose_popup_menu($other_items, $key_items));
    }

    /**
     * Popup menu of the masks the channels of the category are hidden by
     *
     * @param string|null $channel_id focused channel
     * @return array
     */
    protected function create_hide_menu($channel_id)
    {
        $masks = array(
            'tv_screen_hide_plus' => "[\s(]\+\d",
            'tv_screen_hide_orig' => "[Oo]rig|[Uu]ncomp",
            'tv_screen_hide_50' => "\s50|\sFHD",
            'tv_screen_hide_uhd' => "UHD|\s4[KkКк]|\s8[KkКк]",
            'tv_screen_hide_sd' => "hide_sd",
            'tv_screen_hide_string' => "custom_string"
        );

        $menu_items = array();
        foreach ($masks as $key => $mask) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEM_DELETE_BY_STRING, TR::t($key), null, array('hide' => $mask, PARAM_CHANNEL_ID => $channel_id));
        }

        return Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * Dialog of the user's string the channels are hidden by
     *
     * @param string|null $channel_id focused channel
     * @return array
     */
    protected function do_custom_string_dlg($channel_id)
    {
        $defs = array();
        Control_Factory::add_text_field($defs, $this, self::ACTION_CUSTOM_DELETE, '',
            $this->plugin->get_parameter(PARAM_CUSTOM_DELETE_STRING),
            false, false, false, false, Control_Factory::DLG_CONTROLS_WIDTH);

        Control_Factory::add_vgap($defs, 100);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, self::ACTION_CUSTOM_STRING_DLG_APPLY, TR::t('ok'),
            array(PARAM_CHANNEL_ID => $channel_id));
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('tv_screen_hide_string'));
    }

    /**
     * Dialog of the name of the channel over the channels dialog
     *
     * @param string $channel_id
     * @return array
     */
    protected function do_edit_title_dlg($channel_id)
    {
        hd_debug_print(null, true);
        $defs = array();
        $params = array(PARAM_CHANNEL_ID => $channel_id);

        Control_Factory::add_label($defs, TR::t('original'), $this->plugin->get_channel_title($channel_id, true));
        Control_Factory::add_text_field($defs, $this, CONTROL_EDIT_NAME, TR::t('name'),
            $this->plugin->get_channel_title($channel_id, false),
            false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_EDIT_TITLE_APPLY, TR::t('ok'), $params);
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 20);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_EDIT_TITLE_APPLY, TR::t('restore'),
            array(PARAM_CHANNEL_ID => $channel_id, 'restore' => true));
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('edit_list_edit_item'));
    }

    /**
     * Dialog with the live url of the channel. The url is shown for
     * information only, nothing is written back to the channel.
     *
     * @param string $channel_id
     * @return array|null
     */
    protected function do_show_channel_url_dlg($channel_id)
    {
        hd_debug_print(null, true);

        $channel_row = $this->plugin->get_channel_info($channel_id, false);
        if (empty($channel_row)) {
            return null;
        }

        $defs = array();
        try {
            $live_url = htmlspecialchars($this->plugin->generate_stream_url($channel_row, -1, true));
            Control_Factory::add_text_field($defs, $this, self::ACTION_SHOW_CHANNEL_URL, TR::t('live_url'),
                $live_url, false, false, false, false, Control_Factory::DLG_MAX_CONTROLS_WIDTH);
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
            return null;
        }

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_button($defs, TR::t('close'));
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('show_channel_url'), Action_Factory::MAX_DLG_WIDTH);
    }

    /**
     * Password dialog for removing the protection. Uses the adult password
     * of the plugin, the parental control of the box is not involved.
     *
     * @param string $channel_id focused channel
     * @param string[] $channel_ids channels to unprotect
     * @return array
     */
    protected function do_unprotect_password_dlg($channel_id, $channel_ids)
    {
        hd_debug_print(null, true);

        $defs = array();
        Control_Factory::add_vgap($defs, 20);

        Control_Factory::add_text_field($defs, $this, 'pass', TR::t('setup_pass'), '',
            true, true, false, true, Control_Factory::DLG_CONTROLS_WIDTH, true);

        Control_Factory::add_vgap($defs, 50);

        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_CHANNEL_UNPROTECT_PASS_APPLY,
            TR::t('ok'), array(PARAM_CHANNEL_ID => $channel_id, self::PARAM_UNPROTECT_CHANNEL_IDS => json_encode($channel_ids)));
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('setup_enter_pass'));
    }

    /**
     * Removes the protection from the channels
     *
     * @param string|null $channel_id focused channel
     * @param string[] $channel_ids
     * @return array|null
     */
    protected function do_unprotect($channel_id, $channel_ids)
    {
        $this->force_parent_reload = true;
        $this->plugin->set_channel_adult($channel_ids, false);
        $this->items = null;
        return $this->show_channel_dialog($channel_id);
    }

    /**
     * LEFT/RIGHT: the selected channels, or the focused one without a selection, are moved by one step or by a page
     *
     * @param string $channel_id focused channel
     * @param bool $up
     * @return array|null
     */
    protected function move_channels($channel_id, $up)
    {
        $order = array();
        foreach ($this->get_items() as $item) {
            $order[] = $item['id'];
        }

        $moved = empty($this->selected_items) ? array($channel_id) : array_values(array_intersect($order, $this->selected_items));
        if (empty($moved)) {
            return null;
        }

        $top = array_search_id(reset($moved), $order);
        $rest = array_values(array_diff($order, $moved));
        $rest_count = count($rest);
        if ($this->move_mode === self::MOVE_PAGE) {
            // by a page, up to the edge of the list when the rest is shorter
            $pos = $up ? max(0, $top - self::CHANNELS_PER_PAGE) : min($rest_count, $top + self::CHANNELS_PER_PAGE);
            if ($pos === $top) {
                return null;
            }
        } else {
            $pos = $up ? $top - 1 : $top + 1;
            if ($pos < 0 || $pos > $rest_count) {
                return null;
            }
        }

        array_splice($rest, $pos, 0, $moved);
        $this->store_order($rest);

        // the focus follows the focused channel, the first moved one when the focused one is not moved
        return $this->show_channel_dialog(in_array($channel_id, $moved, true) ? $channel_id : reset($moved));
    }

    /**
     * Stores the order of the dialog. The channels the dialog does not show (the adult ones when they are not
     * shown) keep their places, the dialog channels take the other places in their new order.
     *
     * @param string[] $dialog_order
     * @return void
     */
    protected function store_order($dialog_order)
    {
        $group_id = $this->get_group_id();
        $dialog_map = array_flip($dialog_order);
        $next = 0;
        $order = array();
        foreach ($this->plugin->get_channels_order($group_id) as $id) {
            if (isset($dialog_map[$id])) {
                $order[] = $dialog_order[$next++];
            } else {
                $order[] = $id;
            }
        }

        // a channel hidden by an older version has no place in the order: it gets one at the end
        for ($count = count($dialog_order); $next < $count; $next++) {
            $order[] = $dialog_order[$next];
        }

        $this->plugin->store_channels_order_rows($group_id, $order);
        $this->force_parent_reload = true;
        $this->items = null;
    }

    /**
     * Blue key: the selected channels, or the focused one without a selection, are hidden; if the focused channel
     * is hidden, the hidden ones of them are shown. The channels keep their places.
     *
     * @param string $channel_id focused channel
     * @return array|null
     */
    protected function toggle_visible($channel_id)
    {
        $hidden_map = array();
        foreach ($this->get_items() as $item) {
            $hidden_map[$item['id']] = $item['hidden'];
        }

        $show = $hidden_map[$channel_id];
        $channel_ids = array();
        foreach ($this->get_target_channels($channel_id) as $id) {
            if (isset($hidden_map[$id]) && $hidden_map[$id] === $show) {
                $channel_ids[] = $id;
            }
        }
        if (empty($channel_ids)) {
            return null;
        }

        $this->plugin->set_channel_visible($channel_ids, $show);
        $this->force_parent_reload = true;
        $this->items = null;

        return $this->show_channel_dialog($channel_id);
    }

    /**
     * ENTER adds the channel to the selection or removes it
     *
     * @param string $channel_id
     * @return void
     */
    protected function toggle_selected_item($channel_id)
    {
        $pos = array_search_id($channel_id, $this->selected_items);
        if ($pos !== false) {
            array_splice($this->selected_items, $pos, 1);
        } else {
            $this->selected_items[] = $channel_id;
        }
    }

    /**
     * Channels an action is applied to: the selection, or the focused one without a selection
     *
     * @param string $channel_id
     * @return string[]
     */
    protected function get_target_channels($channel_id)
    {
        return empty($this->selected_items) ? array($channel_id) : $this->selected_items;
    }

    /**
     * Channels of the dialog in their order, the hidden ones in their places;
     * for 'all channels' the channels of the shown categories in the order of the categories
     *
     * @return array
     */
    protected function get_items()
    {
        if ($this->items !== null) {
            return $this->items;
        }

        $this->items = array();
        $group_id = $this->get_group_id();
        if ($group_id === null) {
            return $this->items;
        }

        $show_adult = $this->plugin->get_bool_setting(PARAM_SHOW_ADULT);
        if ($group_id === TV_ALL_CHANNELS_GROUP_ID) {
            $group_ids = array();
            foreach ($this->plugin->get_groups_by_order($show_adult) as $group_row) {
                $group_ids[] = $group_row[COLUMN_GROUP_ID];
            }
        } else {
            $group_ids = array($group_id);
        }

        // only the columns of the list: the whole playlist rows of all the channels made every key of a big list slow
        $known = array();
        foreach ($group_ids as $id) {
            foreach ($this->plugin->get_channels_order_info($id, $show_adult) as $row) {
                $this->add_item($known, $row, $id, (bool)$row[COLUMN_DISABLED]);
            }

            // a channel hidden by an older version was removed from the order: it is shown at the end
            foreach ($this->plugin->get_channels($id, PARAM_DISABLED) as $row) {
                if ($show_adult || !safe_get_value($row, COLUMN_ADULT)) {
                    $this->add_item($known, $row, $id, true);
                }
            }
        }

        // a channel that is not in the list any more (protected while the adult ones are not shown) leaves the selection
        $this->selected_items = array_values(array_intersect($this->selected_items, array_keys($known)));

        return $this->items;
    }

    /**
     * @param array $known ids of the channels already added
     * @param array $row row of the channels
     * @param string $group_id
     * @param bool $hidden
     * @return void
     */
    private function add_item(&$known, $row, $group_id, $hidden)
    {
        $id = (string)$row[COLUMN_CHANNEL_ID];
        if (isset($known[$id])) {
            return;
        }

        $known[$id] = true;
        $title = safe_get_value($row, COLUMN_SHOW_TITLE);
        $this->items[] = array(
            'id' => $id,
            'group_id' => $group_id,
            'title' => (string)(empty($title) ? safe_get_value($row, COLUMN_TITLE, $id) : $title),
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
        return max(1, (int)ceil($count / self::CHANNELS_PER_PAGE));
    }

    /**
     * @param string|null $channel_id
     * @return int -1 if there is no such channel
     */
    protected function get_channel_idx($channel_id)
    {
        if ($channel_id === null) {
            return -1;
        }

        foreach ($this->get_items() as $idx => $item) {
            if ($item['id'] === $channel_id) {
                return $idx;
            }
        }

        return -1;
    }

    /**
     * Index of the channel the action is about: from the popup menu item or a dialog over this one,
     * else the focused button of the dialog
     *
     * @param object $user_input
     * @return int|null
     */
    protected function get_focused_idx($user_input)
    {
        if (isset($user_input->{PARAM_CHANNEL_ID})) {
            $idx = $this->get_channel_idx((string)$user_input->{PARAM_CHANNEL_ID});
            return $idx < 0 ? null : $idx;
        }

        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_CHANNEL) !== 0) {
            return null;
        }

        $idx = (int)substr($control_id, strlen(self::CONTROL_CHANNEL));
        $items = $this->get_items();
        return isset($items[$idx]) ? $idx : null;
    }

    /**
     * @param object $user_input
     * @return string|null
     */
    protected function get_focused_channel_id($user_input)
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
