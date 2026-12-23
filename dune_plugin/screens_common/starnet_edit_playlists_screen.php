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
 * Playlists as a dialog, the same as the search history of the media library (Starnet_Vod_Search_Screen):
 * the playlists are buttons, OK on a playlist selects it; the ways to add one are in the popup menu, an empty list has
 * only the 'Add playlist' button. The popup menu of a playlist has all its actions; the keys do the same: LEFT and
 * RIGHT move it up and down, blue opens its settings, INFO shows its info, CLEAR deletes it. P+/P- turn the pages, UP/DOWN past
 * the first or the last row of a page turn it too. The screen has no folder of its own, it is
 * only the handler of the dialogs. The flows that need a folder (provider list, file chooser, playlist settings) close
 * the dialog and show it again at their end.
 * The dialog is shown for a caller (PARAM_SOURCE_WINDOW_ID): its PARAM_END_ACTION is run when the dialog is closed
 * after a change of the active playlist. At the start of the plugin with 'playlists first' (PARAM_START) the selected
 * playlist is loaded and the TV groups are opened.
 */
class Starnet_Edit_Playlists_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'edit_playlists';

    const SCREEN_EDIT_PLAYLIST = 'playlist';

    const ACTION_SHOW_DIALOG = 'show_playlists_dialog';
    const ACTION_ADD_MENU = 'add_playlist_menu';
    const ACTION_ADD_PROVIDER = 'add_provider';
    const ACTION_PROVIDER_DLG_CANCEL = 'provider_dlg_cancel';
    const ACTION_ADD_FILE = 'add_file';
    const ACTION_ADD_FOLDER = 'add_folder';
    const ACTION_ADD_TEXT_LIST = 'add_text_list';
    const ACTION_FILE_PLAYLIST = 'play_list_file';
    const ACTION_FILE_TEXT_LIST = 'text_list_file';

    const ACTION_REMOVE_ITEM_DLG_APPLY = 'remove_item_apply';
    const ACTION_CONFIRM_CLEAR_DLG_APPLY = 'clear_apply_dlg';
    const ACTION_ASSIGN_SHORTCUT_POPUP = 'assign_shortcut';
    const ACTION_SHORTCUT_SELECTED = 'shortcut_selected';
    const ACTION_SHORTCUT_REPLACE_APPLY = 'shortcut_replace_apply';

    // control name of a playlist button: prefix and index of the playlist in the list
    const CONTROL_PLAYLIST = 'pl_item_';
    // control name of the 'Add playlist' button of an empty list: prefix and the page it is shown on
    const CONTROL_ADD = 'pl_add_';

    // the dialog is shown at the start of the plugin ('playlists first'): the selected playlist opens the TV groups
    const PARAM_START = 'start';

    // the dialog has no fixed area: the playlists are shown by pages, so the list does not scroll and the hints of
    // the keys below it are always seen
    const PLAYLISTS_PER_PAGE = 10;

    /**
     * @var array caller of the shown dialog: PARAM_SOURCE_WINDOW_ID, PARAM_END_ACTION, PARAM_START
     */
    protected $dlg_context = array();

    /**
     * @var bool the dialog is on the screen: an action that comes back to it rebuilds it instead of showing a new one
     */
    protected $dlg_open = false;

    /**
     * @var bool the state above was read from the state file: a restarted php_server gets it back from there,
     * the dialog it showed is still on the screen
     */
    protected $state_loaded = false;

    ///////////////////////////////////////////////////////////////////////

    /**
     * Action that shows the playlists dialog
     *
     * @param string|null $source_window_id screen whose $end_action is run after a change of the active playlist
     * @param string $end_action
     * @param bool $start the dialog is shown at the start of the plugin: the selected playlist opens the TV groups
     * @return array|null
     */
    public static function make_show_dialog_action($source_window_id = null, $end_action = ACTION_RELOAD, $start = false)
    {
        $params = array(self::PARAM_START => $start ? 1 : 0);
        if (!empty($source_window_id)) {
            $params[PARAM_SOURCE_WINDOW_ID] = $source_window_id;
            $params[PARAM_END_ACTION] = $end_action;
        }

        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW_DIALOG, null, $params);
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
        ));
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function do_handle_user_input(&$user_input, &$plugin_cookies)
    {
        $control_id = $user_input->control_id;

        if (strpos($control_id, self::CONTROL_ADD) === 0) {
            return $this->create_add_menu();
        }

        if (strpos($control_id, self::CONTROL_PLAYLIST) === 0) {
            return $this->select_playlist($this->get_playlist_id((int)substr($control_id, strlen(self::CONTROL_PLAYLIST))),
                $plugin_cookies);
        }

        switch ($control_id) {
            case self::ACTION_SHOW_DIALOG:
                $this->dlg_context = array(
                    PARAM_SOURCE_WINDOW_ID => safe_get_value($user_input, PARAM_SOURCE_WINDOW_ID),
                    PARAM_END_ACTION => safe_get_value($user_input, PARAM_END_ACTION),
                    self::PARAM_START => (int)safe_get_value($user_input, self::PARAM_START, 0),
                );
                $this->force_parent_reload = false;
                $this->dlg_open = false;
                return $this->show_playlists_dialog($this->get_playlist_idx($this->plugin->get_active_playlist_id()));

            case GUI_EVENT_KEY_RETURN:
            case GUI_EVENT_KEY_TOP_MENU:
                return $this->make_close_action($plugin_cookies);

            case ACTION_INVALIDATE:
                // back to the dialog from a flow that closed it or from a dialog over it
                $playlist_id = safe_get_value($user_input, PARAM_PLAYLIST_ID);
                if (empty($playlist_id)) {
                    $playlist_id = $this->plugin->get_active_playlist_id();
                }
                return $this->show_playlists_dialog($this->get_playlist_idx($playlist_id));

            case ACTION_RELOAD:
            case ACTION_REFRESH_SCREEN:
                // back from the settings of the playlist, ACTION_RELOAD: they were changed
                if ($control_id === ACTION_RELOAD) {
                    $this->force_parent_reload = true;
                }
                return $this->show_playlists_dialog((int)safe_get_value($user_input, 'initial_sel_ndx', -1));

            case GUI_EVENT_KEY_POPUP_MENU:
                $idx = $this->get_selected_idx($user_input);
                return $idx === null ? $this->create_add_menu() : $this->create_popup_menu($idx);

            case self::ACTION_ADD_MENU:
                return $this->create_add_menu();

            case GUI_EVENT_KEY_INFO:
                $playlist_id = $this->get_selected_playlist_id($user_input);
                if ($playlist_id === null) {
                    return null;
                }

                if (!$this->plugin->is_playlist_entry_exist($playlist_id)) {
                    hd_debug_print("Unknown playlist: $playlist_id", true);
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_file_exist'));
                }

                return $this->show_playlist_info($playlist_id);

            case ACTION_EDIT_PLAYLIST_SETTINGS:
                $playlist_id = $this->get_selected_playlist_id($user_input);
                if ($playlist_id === null) {
                    return null;
                }

                return $this->plugin->show_protect_settings_dialog($this,
                    User_Input_Handler_Registry::create_action($this, ACTION_PASSWORD_APPLY, null,
                        array(PARAM_PLAYLIST_ID => $playlist_id)));

            case ACTION_PASSWORD_APPLY:
                return $this->open_playlist_settings($user_input);

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
                $idx = $this->get_selected_idx($user_input);
                $playlist_id = $idx === null ? null : $this->get_playlist_id($idx);
                if ($playlist_id === null) {
                    return null;
                }

                if ($control_id === ACTION_ITEM_UP) {
                    if ($idx === 0) {
                        return null;
                    }
                    $this->plugin->arrange_playlist_order_rows($playlist_id, Ordered_Array::UP);
                    $idx--;
                } else {
                    if ($idx >= $this->plugin->get_all_playlists_count() - 1) {
                        return null;
                    }
                    $this->plugin->arrange_playlist_order_rows($playlist_id, Ordered_Array::DOWN);
                    $idx++;
                }

                return $this->show_playlists_dialog($idx);

            case ACTION_ITEM_DELETE:
                $playlist_id = $this->get_selected_playlist_id($user_input);
                if ($playlist_id === null) {
                    return null;
                }

                return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_msg'), $this,
                    self::ACTION_REMOVE_ITEM_DLG_APPLY, null, 0, array(PARAM_PLAYLIST_ID => $playlist_id));

            case self::ACTION_REMOVE_ITEM_DLG_APPLY:
                $playlist_id = (string)safe_get_value($user_input, PARAM_PLAYLIST_ID, '');
                $idx = $this->get_playlist_idx($playlist_id);
                if ($idx < 0) {
                    return null;
                }

                if ($this->plugin->get_active_playlist_id() === $playlist_id) {
                    $this->force_parent_reload = true;
                }
                hd_debug_print("remove playlist settings: $playlist_id", true);
                $this->plugin->remove_playlist_data($playlist_id, true);
                // the focus stays in place, on the new last playlist when the last one is deleted
                return $this->show_playlists_dialog(min($idx, $this->plugin->get_all_playlists_count() - 1));

            case ACTION_ITEMS_CLEAR:
                return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'),
                    $this, self::ACTION_CONFIRM_CLEAR_DLG_APPLY);

            case self::ACTION_CONFIRM_CLEAR_DLG_APPLY:
                foreach ($this->plugin->get_all_playlists_ids() as $key) {
                    $this->plugin->remove_playlist_data($key, true);
                }
                // the active playlist is gone too: the screen we return to must reload
                $this->force_parent_reload = true;
                return $this->show_playlists_dialog(-1);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                // the keys in the actions map of a dialog replace its own navigation: the plugin moves the focus,
                // past the first or the last row of a page it turns the page
                $idx = $this->get_selected_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                $new_idx = $idx + ($control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                if ($new_idx < 0 || $new_idx >= $this->plugin->get_all_playlists_count()) {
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

                $count = $this->plugin->get_all_playlists_count();
                $new_page = (int)floor($idx / self::PLAYLISTS_PER_PAGE) + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                if ($new_page < 0 || $new_page >= self::get_pages_count($count)) {
                    // no page before the first or after the last one: the focus goes to the first or the last playlist
                    $edge_idx = $new_page < 0 ? 0 : $count - 1;
                    return $edge_idx === $idx ? null : $this->reset_dialog_focus($edge_idx);
                }

                // the focus keeps its row, the last playlist when the last page is shorter
                return $this->reset_dialog_focus(
                    min($new_page * self::PLAYLISTS_PER_PAGE + $idx % self::PLAYLISTS_PER_PAGE, $count - 1));

            case self::ACTION_ADD_PROVIDER:
                $media_url = MediaURL::encode(array(
                    PARAM_SCREEN_ID => Starnet_Edit_Providers_List_Screen::ID,
                    PARAM_SOURCE_WINDOW_ID => static::ID,
                    PARAM_WINDOW_COUNTER => 1,
                    PARAM_END_ACTION => ACTION_EDIT_PROVIDER_DLG,
                    PARAM_CANCEL_ACTION => ACTION_INVALIDATE,
                ));
                return $this->close_dialog_and_run(Action_Factory::open_folder($media_url, TR::t('edit_list_add_provider')));

            case self::ACTION_ADD_FILE:
                return $this->close_dialog_and_run(Starnet_Folder_Screen::make_popup_chooser_action(
                    $this->make_chooser_media_url(array(
                        PARAM_EXTENSION => PLAYLIST_PATTERN,
                        Starnet_Folder_Screen::PARAM_CHOOSE_FILE => self::ACTION_FILE_PLAYLIST,
                    )), TR::t('select_file')));

            case self::ACTION_ADD_FOLDER:
                return $this->close_dialog_and_run(Starnet_Folder_Screen::make_popup_chooser_action(
                    $this->make_chooser_media_url(array(
                        PARAM_EXTENSION => PLAYLIST_PATTERN,
                        Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => ACTION_IMPORT_FOLDER_SELECTED,
                    )), TR::t('edit_list_src_folder')));

            case self::ACTION_ADD_TEXT_LIST:
                return $this->close_dialog_and_run(Starnet_Folder_Screen::make_popup_chooser_action(
                    $this->make_chooser_media_url(array(
                        PARAM_EXTENSION => TEXT_FILE_PATTERN,
                        Starnet_Folder_Screen::PARAM_CHOOSE_FILE => self::ACTION_FILE_TEXT_LIST,
                    )), TR::t('select_file')));

            case ACTION_EXPORT_APPLY_DLG:
                $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
                    array(
                        Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => ACTION_EXPORT_FOLDER_SELECTED,
                        Starnet_Folder_Screen::PARAM_ADD_PARAMS => $user_input->{CONTROL_EDIT_NAME},
                        Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => !is_limited_apk(),
                        PARAM_END_ACTION => ACTION_INVALIDATE,
                    )
                );
                return $this->close_dialog_and_run(Starnet_Folder_Screen::make_chooser_action($media_url, TR::t('select_folder')));

            case ACTION_EXPORT_FOLDER_SELECTED:
                return $this->do_export_playlist($user_input);

            case ACTION_URL_DLG_APPLY:
                return $this->apply_add_url_dlg($user_input);

            case ACTION_PL_TYPE_DLG_APPLY:
                return $this->apply_add_m3u_type($user_input);

            case self::ACTION_FILE_TEXT_LIST:
                return $this->selected_text_file($user_input);

            case self::ACTION_FILE_PLAYLIST:
                return $this->selected_m3u_file($user_input);

            case ACTION_EDIT_PROVIDER_DLG:
                return $this->edit_provider_dlg($user_input);

            case ACTION_EDIT_PROVIDER_DLG_APPLY:
                return $this->apply_edit_provider_dlg($user_input, $plugin_cookies);

            case self::ACTION_PROVIDER_DLG_CANCEL:
                // RETURN in the provider setup dialog: the same as its Cancel button
                return Action_Factory::close_dialog_and_run($this->make_back_action());

            case ACTION_IMPORT_FOLDER_SELECTED:
                return $this->do_select_folder($user_input);

            case self::ACTION_ASSIGN_SHORTCUT_POPUP:
                return $this->create_shortcuts_popup((string)safe_get_value($user_input, PARAM_PLAYLIST_ID, ''));

            case self::ACTION_SHORTCUT_SELECTED:
                if (!isset($user_input->{LIST_IDX}, $user_input->{PARAM_PLAYLIST_ID})) {
                    return null;
                }

                $shortcut = $user_input->{LIST_IDX};
                $playlist_id = $user_input->{PARAM_PLAYLIST_ID};
                $owner_id = $this->get_shortcut_owner($shortcut);
                if ($owner_id !== null && $owner_id !== $playlist_id) {
                    // the key is bound to another playlist: ask before rebinding it
                    $defs = array();
                    $add_params = array(LIST_IDX => $shortcut, PARAM_PLAYLIST_ID => $playlist_id);
                    Control_Factory::add_close_dialog_and_apply_button($defs, $this,
                        self::ACTION_SHORTCUT_REPLACE_APPLY, TR::t('ok'), $add_params);
                    Control_Factory::add_close_dialog_button($defs, TR::t('cancel'));
                    return Action_Factory::show_dialog($defs, TR::t('tv_screen_replace_shortcut_msg'));
                }

                $this->force_parent_reload = true;
                $this->plugin->set_playlist_shortcut($playlist_id, $shortcut);
                return $this->show_playlists_dialog($this->get_playlist_idx($playlist_id));

            case self::ACTION_SHORTCUT_REPLACE_APPLY:
                if (!isset($user_input->{LIST_IDX}, $user_input->{PARAM_PLAYLIST_ID})) {
                    return null;
                }

                $shortcut = $user_input->{LIST_IDX};
                $playlist_id = $user_input->{PARAM_PLAYLIST_ID};
                $owner_id = $this->get_shortcut_owner($shortcut);
                if ($owner_id !== null && $owner_id !== $playlist_id) {
                    $this->plugin->set_playlist_shortcut($owner_id, '');
                }
                $this->force_parent_reload = true;
                $this->plugin->set_playlist_shortcut($playlist_id, $shortcut);
                return $this->show_playlists_dialog($this->get_playlist_idx($playlist_id));
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    /// the dialog

    /**
     * Shows the dialog with the focus on the playlist, or rebuilds it if it is on the screen
     *
     * @param int $idx index of the playlist, -1 - the first one
     * @return array
     */
    protected function show_playlists_dialog($idx)
    {
        $count = $this->plugin->get_all_playlists_count();
        $idx = max(0, min((int)$idx, $count - 1));
        $page = (int)floor($idx / self::PLAYLISTS_PER_PAGE);
        $sel_ndx = $idx - $page * self::PLAYLISTS_PER_PAGE;

        if ($this->dlg_open) {
            return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $sel_ndx);
        }

        $this->dlg_open = true;
        $keys = array(
            GUI_EVENT_KEY_RETURN => GUI_EVENT_KEY_RETURN,
            GUI_EVENT_KEY_TOP_MENU => GUI_EVENT_KEY_TOP_MENU,
            GUI_EVENT_KEY_POPUP_MENU => GUI_EVENT_KEY_POPUP_MENU,
            GUI_EVENT_KEY_INFO => GUI_EVENT_KEY_INFO,
            GUI_EVENT_KEY_CLEAR => ACTION_ITEM_DELETE,
            GUI_EVENT_KEY_LEFT => ACTION_ITEM_UP,
            GUI_EVENT_KEY_RIGHT => ACTION_ITEM_DOWN,
            GUI_EVENT_KEY_D_BLUE => ACTION_EDIT_PLAYLIST_SETTINGS,
            GUI_EVENT_KEY_UP => GUI_EVENT_KEY_UP,
            GUI_EVENT_KEY_DOWN => GUI_EVENT_KEY_DOWN,
            GUI_EVENT_KEY_P_PLUS => GUI_EVENT_KEY_P_PLUS,
            GUI_EVENT_KEY_P_MINUS => GUI_EVENT_KEY_P_MINUS,
        );
        $actions = array();
        foreach ($keys as $key => $action_id) {
            $actions[$key] = User_Input_Handler_Registry::create_action($this, $action_id);
        }

        // the dialog is not closed by RETURN itself: the plugin closes it and reloads the caller
        // when the active playlist was changed
        return Action_Factory::show_dialog($this->get_dialog_defs($page), TR::t('setup_channels_src_choose_playlists'),
            0, false,
            array(
                'initial_sel_ndx' => $sel_ndx,
                'actions' => $actions,
                'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * Sets the page of the playlist again with the focus on it
     *
     * @param int $idx index of the playlist
     * @return array
     */
    protected function reset_dialog_focus($idx)
    {
        $page = (int)floor($idx / self::PLAYLISTS_PER_PAGE);
        return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $idx - $page * self::PLAYLISTS_PER_PAGE);
    }

    /**
     * Closes the dialog; the caller is reloaded when the active playlist was changed. Otherwise the media library
     * tabs of the top menu are written again: a provider playlist renamed or added here changes them
     *
     * @param object $plugin_cookies
     * @return array
     */
    protected function make_close_action(&$plugin_cookies)
    {
        $post_action = null;
        if ($this->force_parent_reload) {
            $this->force_parent_reload = false;
            $source_window = safe_get_value($this->dlg_context, PARAM_SOURCE_WINDOW_ID);
            $end_action = safe_get_value($this->dlg_context, PARAM_END_ACTION);
            if (!empty($source_window) && !empty($end_action)) {
                hd_debug_print("Force parent reload: $source_window action: $end_action", true);
                $this->plugin->reset_channels();
                $post_action = User_Input_Handler_Registry::create_screen_action($source_window, $end_action);
            }
        }

        if ($post_action === null) {
            // the reload of the caller rebuilds the tabs itself (Action_Factory::invalidate_epfs_folders())
            $post_action = Starnet_Epfs_Handler::take_vod_strip_reload_action($plugin_cookies);
        }

        return $this->close_dialog_and_run($post_action);
    }

    /**
     * The dialog is closed before a flow that opens a folder or the file chooser; the flow shows it again at its end
     *
     * @param array|null $post_action
     * @return array
     */
    protected function close_dialog_and_run($post_action)
    {
        $this->dlg_open = false;
        return Action_Factory::close_dialog_and_run($post_action);
    }

    /**
     * Action that shows the dialog again with the focus on the playlist, the active one if none is given
     *
     * @param string|null $playlist_id
     * @return array
     */
    protected function make_back_action($playlist_id = null)
    {
        return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE, null,
            empty($playlist_id) ? null : array(PARAM_PLAYLIST_ID => $playlist_id));
    }

    /**
     * OK on a playlist: it becomes the active one
     *
     * @param string|null $playlist_id
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function select_playlist($playlist_id, &$plugin_cookies)
    {
        if ($playlist_id === null) {
            return null;
        }

        $params = $this->plugin->get_playlist_parameters($playlist_id);
        if (safe_get_value($params, PARAM_TYPE) === PARAM_FILE) {
            // a file on a network share is mounted again if needed
            $file_path = Default_Dune_Plugin::get_playlist_file_path($params);
            if ($file_path === false) {
                return Action_Factory::show_title_dialog(TR::t('err_mount'), safe_get_value($params, PARAM_URI));
            }
            if (!file_exists($file_path)) {
                return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_error_file_not_found'));
            }
        }

        if (safe_get_value($this->dlg_context, self::PARAM_START)) {
            // 'playlists first': the selected playlist opens the TV groups
            $this->force_parent_reload = false;
            $this->plugin->set_active_playlist_id($playlist_id);
            $this->plugin->reset_channels();
            $actions = array();
            if (!$this->plugin->load_channels($plugin_cookies)) {
                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                $actions[] = Action_Factory::open_folder(
                    Starnet_Tv_Groups_Screen::ID,
                    $this->plugin->get_plugin_title(),
                    null,
                    null,
                    Action_Factory::show_title_dialog(TR::t('err_load_playlist'), Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST))
                );
            } else {
                hd_debug_print('action: launch open', true);
                $actions[] = Action_Factory::refresh_entry_points();
                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                $actions[] = Action_Factory::open_folder(Starnet_Tv_Groups_Screen::ID, $this->plugin->get_plugin_title());
            }

            return $this->close_dialog_and_run(Action_Factory::composite($actions));
        }

        if ($playlist_id !== $this->plugin->get_active_playlist_id()) {
            $this->plugin->set_active_playlist_id($playlist_id);
            $this->force_parent_reload = true;
        }

        return $this->make_close_action($plugin_cookies);
    }

    /**
     * Settings of the playlist, after the password of the settings if it is set
     *
     * @param object $user_input
     * @return array|null
     */
    protected function open_playlist_settings($user_input)
    {
        $playlist_id = (string)safe_get_value($user_input, PARAM_PLAYLIST_ID, '');
        if (isset($user_input->{PARAM_ACTION})) {
            // the password dialog brings the asked action as json
            $pass_settings = $this->plugin->get_parameter(PARAM_SETTINGS_PASSWORD);
            if (!empty($pass_settings) && (string)$pass_settings !== (string)safe_get_value($user_input, 'pass', '')) {
                return Action_Factory::show_error(false, TR::t('err_bad_pass'));
            }

            $action = json_decode($user_input->{PARAM_ACTION});
            if (isset($action->params->{PARAM_PLAYLIST_ID})) {
                $playlist_id = (string)$action->params->{PARAM_PLAYLIST_ID};
            }
        }

        if (empty($playlist_id) || !$this->plugin->is_playlist_entry_exist($playlist_id)) {
            hd_debug_print("Unknown playlist: $playlist_id", true);
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_file_exist'));
        }

        $this->plugin->init_playlist_settings_db($playlist_id);
        // the settings screen comes back with the index of the playlist (ACTION_RELOAD or ACTION_REFRESH_SCREEN)
        return $this->close_dialog_and_run(Action_Factory::open_folder(
            Starnet_Setup_Playlist_Screen::make_controls_media_url_str(static::ID, $this->get_playlist_idx($playlist_id), $playlist_id),
            TR::t('setup_playlist')
        ));
    }

    /**
     * Buttons of a page of the dialog: the playlists of the page, the hints of the keys below; an empty list has only
     * the 'Add playlist' button
     *
     * @param int $page
     * @return array
     */
    protected function get_dialog_defs($page = 0)
    {
        $playlist_ids = $this->plugin->get_all_playlists_ids();
        $count = count($playlist_ids);
        $pages = self::get_pages_count($count);
        $page = max(0, min($page, $pages - 1));

        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        if ($count === 0) {
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_ADD . $page,
                Starnet_Vod_Search_Screen::make_button_caption(TR::t('add_playlist'), get_image_path('add.png')), null,
                Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
        }

        $active_id = $this->plugin->get_active_playlist_id();
        foreach (array_slice($playlist_ids, $page * self::PLAYLISTS_PER_PAGE, self::PLAYLISTS_PER_PAGE, true) as $idx => $playlist_id) {
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_PLAYLIST . $idx,
                $this->make_playlist_caption($playlist_id, $playlist_id === $active_id), null,
                Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
        }

        if ($count !== 0) {
            // the keys of a playlist: the arrows that move it, then the color keys; the popup menu has the same actions
            // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
            $missing = 0;
            if ($pages > 1) {
                $missing = self::PLAYLISTS_PER_PAGE - min(self::PLAYLISTS_PER_PAGE, $count - $page * self::PLAYLISTS_PER_PAGE);
            }
            Control_Factory::add_vgap($defs, 20 + $missing * Starnet_Vod_Search_Screen::DLG_ROW_STEP);
            Control_Factory::add_smart_label($defs, Starnet_Vod_Search_Screen::make_key_hints(array(
                array(null, array(get_image_path('arrow_left_btn.png'), get_image_path('arrow_up.png')), null),
                array(null, array(get_image_path('arrow_right_btn.png'), get_image_path('arrow_down.png')), null),
                array(Starnet_Vod_Search_Screen::KEY_BLUE_ICON, get_image_path('settings.png'), null),
                array(Starnet_Vod_Search_Screen::KEY_POPUP_ICON, null, null),
                array(Starnet_Vod_Search_Screen::KEY_CLEAR_ICON, null, null),
            ), $page, $pages));
        }

        return $defs;
    }

    /**
     * Caption of the button of a playlist: its icon, name, provider and shortcut; a check mark before it marks the
     * active playlist, a cross in the same column a playlist file that is missing
     *
     * @param string $playlist_id
     * @param bool $active
     * @return string
     */
    protected function make_playlist_caption($playlist_id, $active)
    {
        $params = $this->plugin->get_playlist_parameters($playlist_id);
        $title = safe_get_value($params, PARAM_NAME, '');
        if (empty($title)) {
            $title = 'Unnamed';
        }

        $missed = false;
        $type = safe_get_value($params, PARAM_TYPE);
        if ($type === PARAM_PROVIDER) {
            $provider = $this->plugin->create_provider_class(safe_get_value($params, PARAM_PROVIDER));
            if (is_null($provider)) {
                $missed = true;
                $title = "Unknown provider - $playlist_id";
                $icon = get_image_path('iptv.png');
            } else {
                if ($title !== $provider->getName()) {
                    $title .= " ({$provider->getName()})";
                }
                $icon = $provider->getLogo();
            }
        } else {
            $uri = safe_get_value($params, PARAM_URI);
            // a network share is not mounted only to draw the list, it is checked when the playlist is selected
            $missed = ($type === PARAM_FILE && !empty($uri)
                && !Default_Dune_Plugin::is_network_file_playlist($params) && !file_exists($uri));
            $icon = get_image_path($type === PARAM_LINK ? 'link.png' : 'm3u_file.png');
        }

        $shortcut = $this->plugin->get_playlist_shortcut($playlist_id);
        if (!empty($shortcut)) {
            // the shortcut is the key event (key_1), the digit is shown
            $title = "$title - (" . str_replace('key_', '', $shortcut) . ')';
        }

        // the check mark of the active playlist and the cross of a missing file share the column before the icon
        $mark = $active;
        if (!$active && $missed) {
            $mark = get_image_path('del.png');
        }

        return Starnet_Vod_Search_Screen::make_button_caption(htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
            empty($icon) ? null : htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'), array(), $mark);
    }

    /**
     * Popup menu of a playlist: its other actions, then the actions of the keys in the order of the keys
     *
     * @param int $idx
     * @return array|null
     */
    protected function create_popup_menu($idx)
    {
        hd_debug_print(null, true);

        $playlist_id = $this->get_playlist_id($idx);
        if ($playlist_id === null) {
            return null;
        }

        $params = array(PARAM_PLAYLIST_ID => $playlist_id);
        $other_items = array();
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            GUI_EVENT_KEY_INFO, TR::t('playlist_info_dlg'), 'info.png', $params);
        if ($this->plugin->is_full_size_remote()) {
            $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                self::ACTION_ASSIGN_SHORTCUT_POPUP, TR::t('tv_screen_assign_shortcut'), null, $params);
        }
        $other_items[] = Control_Factory::menu_separator();
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_ADD_MENU, TR::t('add_playlist'), 'add.png');
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_ITEM_DELETE, TR::t('delete_clear'), 'remove.png', $params);
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_ITEMS_CLEAR, TR::t('clear_the_list'), 'brush.png');

        $key_items = array();
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_EDIT_PLAYLIST_SETTINGS, TR::t('setup_playlist'), Starnet_Vod_Search_Screen::KEY_BLUE_ICON, $params);

        return Action_Factory::show_popup_menu(Control_Factory::compose_popup_menu($other_items, $key_items));
    }

    /**
     * Menu of 'Add playlist': the ways to add a playlist, export and clear of the list
     *
     * @return array
     */
    protected function create_add_menu()
    {
        hd_debug_print(null, true);

        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_ADD_PROVIDER, TR::t('edit_list_add_provider'), 'iptv.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($this->do_add_url_dlg(),
            TR::t('edit_list_add_url'), 'link.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_ADD_FILE, TR::t('select_file'), 'm3u_file.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_ADD_FOLDER, TR::t('edit_list_folder_path'), 'folder.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_ADD_TEXT_LIST, TR::t('edit_list_import_list'), 'text_file.png');

        if ($this->plugin->get_all_playlists_count() !== 0) {
            $menu_items[] = Control_Factory::menu_separator();
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
                $this->plugin->show_export_dialog($this, 'playlists_export.txt'), TR::t('export_list'));
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEMS_CLEAR, TR::t('clear_the_list'), 'brush.png');
        }

        return Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * @param int $count number of the playlists
     * @return int
     */
    private static function get_pages_count($count)
    {
        return max(1, (int)ceil($count / self::PLAYLISTS_PER_PAGE));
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
        if (strpos($control_id, self::CONTROL_ADD) === 0) {
            return (int)substr($control_id, strlen(self::CONTROL_ADD));
        }

        $idx = $this->get_selected_idx($user_input);
        return $idx === null ? 0 : (int)floor($idx / self::PLAYLISTS_PER_PAGE);
    }

    /**
     * Index of the playlist the action is about: from the popup menu item or the focused button of the dialog
     *
     * @param object $user_input
     * @return int|null null when 'Add playlist' or nothing is focused
     */
    protected function get_selected_idx($user_input)
    {
        if (isset($user_input->{PARAM_PLAYLIST_ID})) {
            $idx = $this->get_playlist_idx($user_input->{PARAM_PLAYLIST_ID});
            return $idx < 0 ? null : $idx;
        }

        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_PLAYLIST) !== 0) {
            return null;
        }

        return (int)substr($control_id, strlen(self::CONTROL_PLAYLIST));
    }

    /**
     * @param object $user_input
     * @return string|null
     */
    protected function get_selected_playlist_id($user_input)
    {
        $idx = $this->get_selected_idx($user_input);
        return $idx === null ? null : $this->get_playlist_id($idx);
    }

    /**
     * @param int $idx
     * @return string|null
     */
    protected function get_playlist_id($idx)
    {
        $playlist_ids = $this->plugin->get_all_playlists_ids();
        return isset($playlist_ids[$idx]) ? (string)$playlist_ids[$idx] : null;
    }

    /**
     * @param string|null $playlist_id
     * @return int -1 if there is no such playlist
     */
    protected function get_playlist_idx($playlist_id)
    {
        if (empty($playlist_id)) {
            return -1;
        }

        $idx = array_search_id((string)$playlist_id, $this->plugin->get_all_playlists_ids());
        return $idx === false ? -1 : (int)$idx;
    }

    /**
     * Media url of the file or folder chooser: its end (RETURN, cancel) shows the dialog again
     *
     * @param array $params
     * @return string
     */
    protected function make_chooser_media_url($params)
    {
        return Starnet_Folder_Screen::make_callback_media_url_str(static::ID, safe_merge_array($params,
            array(
                Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
                Starnet_Folder_Screen::PARAM_READ_ONLY => true,
                PARAM_END_ACTION => ACTION_INVALIDATE,
            )
        ));
    }

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// the actions of a playlist and the ways to add one

    /**
     * @param string $playlist_id
     * @return array|null
     */
    protected function show_playlist_info($playlist_id)
    {
        hd_debug_print(null, true);
        $playlist_params = $this->plugin->get_playlist_parameters($playlist_id);
        $type = safe_get_value($playlist_params, PARAM_TYPE);
        $vod_url = '';
        $defs = array();
        if ($type === PARAM_PROVIDER) {
            $provider = $this->plugin->get_provider($playlist_id);
            if (is_null($provider)) {
                return null;
            }
            Control_Factory::format_smart_label($defs, TR::load('provider_url'), $provider->getProviderUrl());

            if ($provider->GetPlaylistIptvId() === DIRECT_FILE_PLAYLIST_ID) {
                $playlist_url = $provider->GetPlaylistIptvUrl();
            } else {
                $provider->request_provider_token();
                $playlist_url = $provider->replace_macros($provider->getApiCommand(API_COMMAND_GET_PLAYLIST));
            }

            if ($provider->hasApiCommand(API_COMMAND_GET_VOD)) {
                $vod_url = $provider->replace_macros($provider->GetPlaylistVodUrl());
            }
        } else {
            $playlist_url = safe_get_value($playlist_params, PARAM_URI);
        }

        if (!empty($playlist_url)) {
            Control_Factory::format_smart_label($defs, TR::load('playlist_url'), htmlspecialchars($playlist_url));
        }

        if (!empty($vod_url)) {
            Control_Factory::format_smart_label($defs, TR::load('vod_url'), htmlspecialchars($vod_url));
        }

        Control_Factory::add_vgap($defs, 15);
        Control_Factory::add_ok_button($defs, true);

        return Action_Factory::show_dialog($defs, TR::t('playlist_info_dlg'), Action_Factory::MAX_DLG_WIDTH);
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function edit_provider_dlg($user_input)
    {
        $playlist_id = safe_get_value($user_input, COLUMN_PLAYLIST_ID, '');
        if (empty($playlist_id)) {
            // add new provider
            $provider = $this->plugin->create_provider_class($user_input->{PARAM_PROVIDER});
        } else {
            // Edit existing
            $provider = $this->plugin->get_provider($playlist_id);
        }

        // the playlists dialog was closed for the list of providers: every way out of here shows it again
        if (is_null($provider)) {
            return $this->make_back_action();
        }

        $defs = $provider->GetSetupUI($provider->getName(), $playlist_id, $this, ACTION_INVALIDATE);
        if (empty($defs)) {
            return $this->make_back_action();
        }

        return Action_Factory::show_dialog($defs, "{$provider->getName()} ({$provider->getId()})", Action_Factory::DEF_DLG_WIDTH,
            false,
            array('actions' => array(
                GUI_EVENT_KEY_RETURN => User_Input_Handler_Registry::create_action($this, self::ACTION_PROVIDER_DLG_CANCEL))));
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function apply_edit_provider_dlg($user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        // edit existing or new provider
        $playlist_id = safe_get_value($user_input, CONTROL_EDIT_ITEM, '');
        if (empty($playlist_id)) {
            // create new provider
            $provider = $this->plugin->create_provider_class($user_input->{PARAM_PROVIDER});
        } else {
            // edit existing
            $provider = $this->plugin->get_provider($playlist_id);
        }

        if (is_null($provider)) {
            return null;
        }

        $res = $provider->ApplySetupUI($user_input);

        if ($res === null) {
            $error_action = Action_Factory::show_error(false, TR::t('err_incorrect_access_data'));
        } else if (is_array($res)) {
            $error_action = $res;
        } else {
            $error_action = null;
        }

        if ($error_action !== null) {
            // failed to add a new provider: remove the entry saved before the check
            // and return to the list of available providers
            if (empty($playlist_id)) {
                $failed_playlist_id = $provider->get_provider_playlist_id();
                if (!empty($failed_playlist_id)) {
                    $this->plugin->remove_playlist_data($failed_playlist_id, true);
                }

                $media_url = MediaURL::encode(array(
                    PARAM_SCREEN_ID => Starnet_Edit_Providers_List_Screen::ID,
                    PARAM_SOURCE_WINDOW_ID => static::ID,
                    PARAM_WINDOW_COUNTER => 1,
                    PARAM_END_ACTION => ACTION_EDIT_PROVIDER_DLG,
                    PARAM_CANCEL_ACTION => ACTION_INVALIDATE,
                ));

                return $this->close_dialog_and_run(
                    Action_Factory::open_folder($media_url, TR::t('edit_list_add_provider'), null, null, $error_action));
            }

            return $error_action;
        }

        // only the active playlist is loaded, setup of another provider does not need to reload it
        if ($this->plugin->get_active_playlist_id() === $res) {
            $this->force_parent_reload = true;
            if (!$this->plugin->load_channels($plugin_cookies, true)) {
                return Action_Factory::show_title_dialog(TR::t('err_load_playlist'),
                    Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST), $this->make_back_action($res));
            }
        }

        return $this->show_playlists_dialog($this->get_playlist_idx($res));
    }

    /**
     * @param string $playlist_id
     * @return array|null
     */
    protected function create_shortcuts_popup($playlist_id)
    {
        if (empty($playlist_id)) {
            return null;
        }

        $selected = '';
        $owners = array();
        foreach ($this->plugin->get_playlists_shortcuts() as $row) {
            $owners[$row[PARAM_SHORTCUT]] = $row[COLUMN_PLAYLIST_ID];
            if ($row[COLUMN_PLAYLIST_ID] === $playlist_id) {
                $selected = $row[PARAM_SHORTCUT];
            }
        }

        $menu_items = array();
        $keys = array(GUI_EVENT_KEY_1, GUI_EVENT_KEY_2, GUI_EVENT_KEY_3, GUI_EVENT_KEY_4, GUI_EVENT_KEY_5,
            GUI_EVENT_KEY_6, GUI_EVENT_KEY_7, GUI_EVENT_KEY_8, GUI_EVENT_KEY_9, GUI_EVENT_KEY_0);
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
            self::ACTION_SHORTCUT_SELECTED,
            TR::t('no'),
            empty($selected) ? "check.png" : null,
            array(LIST_IDX => '', PARAM_PLAYLIST_ID => $playlist_id)
        );
        foreach ($keys as $key) {
            $caption = str_replace('key_', '', $key);
            if (isset($owners[$key])) {
                $caption .= " ({$this->get_playlist_display_name($owners[$key])})";
            }
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                self::ACTION_SHORTCUT_SELECTED,
                $caption,
                $selected === $key ? "check.png" : null,
                array(LIST_IDX => $key, PARAM_PLAYLIST_ID => $playlist_id)
            );
        }

        return Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * @param string $shortcut
     * @return string|null id of the playlist the shortcut is bound to
     */
    protected function get_shortcut_owner($shortcut)
    {
        if ($shortcut === '') {
            return null;
        }

        foreach ($this->plugin->get_playlists_shortcuts() as $row) {
            if ($row[PARAM_SHORTCUT] === $shortcut) {
                return $row[COLUMN_PLAYLIST_ID];
            }
        }

        return null;
    }

    /**
     * @param string $playlist_id
     * @return string
     */
    protected function get_playlist_display_name($playlist_id)
    {
        $params = $this->plugin->get_playlist_parameters($playlist_id);
        $name = safe_get_value($params, PARAM_NAME, '');
        if (empty($name) && safe_get_value($params, PARAM_TYPE) === PARAM_PROVIDER) {
            $provider = $this->plugin->create_provider_class(safe_get_value($params, PARAM_PROVIDER));
            if (!is_null($provider)) {
                $name = $provider->getName();
            }
        }

        return empty($name) ? $playlist_id : $name;
    }

    /**
     * @return array|null
     */
    protected function do_add_url_dlg()
    {
        hd_debug_print(null, true);
        $defs = array();

        $params = array();

        $window_title = TR::t('edit_list_add_url');
        $mapper_ops = Default_Dune_Plugin::get_id_detect_mapper();
        Control_Factory::add_vgap($defs, 20);

        $name = '';
        Control_Factory::add_label($defs, '', TR::t('name'), -10);
        Control_Factory::add_text_field($defs, $this, CONTROL_EDIT_NAME, '', $name,
            false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

        $opts_idx = CONTROL_PLAYLIST_IPTV;
        $opts[CONTROL_PLAYLIST_IPTV] = TR::t('edit_list_playlist_iptv');
        $opts[CONTROL_PLAYLIST_VOD] = TR::t('edit_list_playlist_vod');
        Control_Factory::add_label($defs, '', TR::t('edit_list_playlist_type'), -10);
        Control_Factory::add_combobox($defs, $this, CONTROL_EDIT_TYPE, '', $opts_idx,
            $opts, Control_Factory::DLG_CONTROLS_WIDTH);

        $url = 'http://';
        Control_Factory::add_label($defs, '', TR::t('url'), -10);
        Control_Factory::add_text_field($defs, $this, CONTROL_URL_PATH, '', $url,
            false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

        $mapper = CONTROL_DETECT_ID;
        Control_Factory::add_label($defs, '', TR::t('edit_list_playlist_detect_id'), -10);
        Control_Factory::add_combobox($defs, $this, CONTROL_DETECT_ID, '',
            $mapper, $mapper_ops, Control_Factory::DLG_CONTROLS_WIDTH, $params, true);

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_URL_DLG_APPLY, TR::t('ok'));
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, $window_title);
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function apply_add_url_dlg($user_input)
    {
        hd_debug_print(null, true);

        $uri = safe_get_value($user_input, CONTROL_URL_PATH, '');
        if (!is_proto_http($uri)) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_incorrect_url'));
        }

        try {
            $name = safe_get_value($user_input, CONTROL_EDIT_NAME, '');
            $pl_type = safe_get_value($user_input, CONTROL_EDIT_TYPE, CONTROL_PLAYLIST_IPTV);
            $detect_id = safe_get_value($user_input, CONTROL_DETECT_ID, CONTROL_DETECT_ID);

            $post_action = $this->add_playlist($uri, PARAM_LINK, $name, $detect_id, $pl_type);
        } catch (Exception $ex) {
            hd_debug_print('Problem with download playlist');
            print_backtrace_exception($ex);
            $post_action = Action_Factory::show_title_dialog(TR::t('err_load_playlist'), $ex->getMessage());
        }

        return $post_action;
    }

    /**
     * Type of the chosen playlist file. The playlists dialog was closed for the file chooser: cancel shows it again
     *
     * @param string $uri
     * @return array|null
     */
    protected function do_add_m3u_type($uri)
    {
        hd_debug_print(null, true);
        $defs = array();
        $params = array();

        Control_Factory::add_vgap($defs, 20);

        $name = basename($uri);
        Control_Factory::add_label($defs, '', TR::t('name'), -10);
        Control_Factory::add_text_field($defs, $this, CONTROL_EDIT_NAME, '', $name,
            false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

        $opts[CONTROL_PLAYLIST_IPTV] = TR::t('edit_list_playlist_iptv');
        $opts[CONTROL_PLAYLIST_VOD] = TR::t('edit_list_playlist_vod');
        Control_Factory::add_label($defs, '', TR::t('edit_list_playlist_type'), -10);
        Control_Factory::add_combobox($defs, $this, CONTROL_EDIT_TYPE, '',
            CONTROL_PLAYLIST_IPTV, $opts, Control_Factory::DLG_CONTROLS_WIDTH);

        $mapper_ops = Default_Dune_Plugin::get_id_detect_mapper();
        Control_Factory::add_label($defs, '', TR::t('edit_list_playlist_detect_id'), -10);
        Control_Factory::add_combobox($defs, $this, CONTROL_DETECT_ID, '',
            CONTROL_DETECT_ID, $mapper_ops, Control_Factory::DLG_CONTROLS_WIDTH, $params, true);

        $param = array(CONTROL_URL_PATH => $uri);
        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_PL_TYPE_DLG_APPLY, TR::t('ok'), $param);
        Control_Factory::add_custom_close_dialog_and_apply_button($defs, 'cancel', TR::t('cancel'),
            Control_Factory::DLG_BUTTON_WIDTH, $this->make_back_action());
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('edit_list_playlist_type'));
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function apply_add_m3u_type($user_input)
    {
        hd_debug_print(null, true);

        try {
            $file_path = safe_get_value($user_input, CONTROL_URL_PATH);
            if (empty($file_path)) {
                return $this->make_back_action();
            }

            $pl_type = safe_get_value($user_input, CONTROL_EDIT_TYPE, CONTROL_PLAYLIST_IPTV);
            $detect_id = safe_get_value($user_input, CONTROL_DETECT_ID, CONTROL_DETECT_ID);
            $name = safe_get_value($user_input, CONTROL_EDIT_NAME);

            $post_action = $this->add_playlist($file_path, PARAM_FILE, $name, $detect_id, $pl_type);
        } catch (Exception $ex) {
            hd_debug_print('Problem with download playlist');
            print_backtrace_exception($ex);
            $post_action = Action_Factory::show_title_dialog(TR::t('err_load_playlist'), $ex->getMessage(),
                $this->make_back_action());
        }

        return $post_action;
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function selected_text_file($user_input)
    {
        $selected_media_url = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});

        $file_path = $selected_media_url->{PARAM_FILEPATH};
        hd_debug_print("Choosed file: $file_path", true);
        if (smb_tree::is_remote_path($file_path)) {
            // a smb file of Android TV: read from a local copy
            $local_path = get_temp_path('smb_text_list.txt');
            $lines = smb_tree::smb_download($file_path, $local_path) ? readlines($local_path) : false;
            safe_unlink($local_path);
        } else {
            $lines = readlines($file_path);
        }
        if ($lines === false || (count($lines) === 1 && trim($lines[0]) === '')) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_empty_file'), $this->make_back_action());
        }

        $old_count = $this->plugin->get_all_playlists_count();
        $new_count = $old_count;
        $lines[0] = trim($lines[0], "\x0B\xEF\xBB\xBF");
        foreach ($lines as $uri) {
            $uri = trim($uri);
            hd_debug_print("Load string: '$uri'", true);

            /** @var array $m */
            if (preg_match(HTTP_PATTERN, $uri, $m)) {
                hd_debug_print("import link: '$uri'", true);
                try {
                    $this->add_playlist($uri, PARAM_LINK, '', CONTROL_DETECT_ID, CONTROL_PLAYLIST_IPTV);
                    ++$new_count;
                } catch (Exception $ex) {
                    hd_debug_print("Problem importing '$uri' " . $ex->getMessage());
                }
                continue;
            }

            if (!preg_match(PROVIDER_PATTERN, $uri, $m)) {
                hd_debug_print("can't recognize: $uri");
                continue;
            }

            hd_debug_print("import provider $m[1]:", true);
            $provider = $this->plugin->create_provider_class($m[1]);
            if (is_null($provider)) {
                hd_debug_print("Unknown provider ID: $m[1]");
                continue;
            }

            $playlist_id = '';
            $params = $provider->fill_default_provider_info($m, $playlist_id);
            if ($params === false) {
                hd_debug_print("Incorrect provider parameters: $m[2]");
                continue;
            }

            // the same id as for the playlist created by the provider setup dialog
            if (empty($playlist_id)) {
                $playlist_id = Hashed_Array::hash($uri);
            }
            if ($this->plugin->is_playlist_entry_exist($playlist_id)) {
                hd_debug_print("already exist: $playlist_id", true);
                continue;
            }

            ++$new_count;
            hd_debug_print('imported playlist: ' . $params, true);
            $this->plugin->set_playlist_parameters($playlist_id, $params);
        }

        if ($old_count === $new_count) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_no_files'), $this->make_back_action());
        }

        return Action_Factory::show_title_dialog(TR::t('information'),
            TR::t('edit_list_added__2', $new_count - $old_count, count($lines)), $this->make_back_action());
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function selected_m3u_file($user_input)
    {
        $selected_media_url = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});

        $file_params = Default_Dune_Plugin::make_file_playlist_params($selected_media_url->{PARAM_FILEPATH});
        if ($this->plugin->is_playlist_entry_exist(Hashed_Array::hash($file_params[PARAM_URI]))) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_file_exist'), $this->make_back_action());
        }

        return $this->do_add_m3u_type($selected_media_url->{PARAM_FILEPATH});
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function do_select_folder($user_input)
    {
        hd_debug_print(null, true);

        $selected_media_url = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
        $folder = $selected_media_url->{PARAM_FILEPATH};
        $pattern = "/\.(" . PLAYLIST_PATTERN . ")$/i";
        // a smb folder of Android TV: listed by smbclient
        $files = smb_tree::is_remote_path($folder) ? smb_tree::smb_list_files($folder, $pattern) : glob_dir($folder, $pattern);
        if (empty($files)) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_no_files'), $this->make_back_action());
        }

        $old_count = $this->plugin->get_all_playlists_count();
        foreach ($files as $file) {
            $file_params = Default_Dune_Plugin::make_file_playlist_params($file);
            if ($this->plugin->is_playlist_entry_exist(Hashed_Array::hash($file_params[PARAM_URI]))) continue;
            try {
                $this->add_playlist($file, PARAM_FILE, '', CONTROL_DETECT_ID, CONTROL_PLAYLIST_IPTV);
            } catch (Exception $ex) {
                hd_debug_print("Problem importing '$file' " . $ex->getMessage());
            }
        }

        $new_count = $this->plugin->get_all_playlists_count();
        return Action_Factory::show_title_dialog(TR::t('information'),
            TR::t('edit_list_added__2', $new_count - $old_count, count($files)), $this->make_back_action());
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function do_export_playlist($user_input)
    {
        $list_playlists = '';
        $playlists = $this->plugin->get_all_playlists_ids();
        foreach ($playlists as $playlist_id) {
            $str_value = '';
            $params = $this->plugin->get_playlist_parameters($playlist_id);
            $type = safe_get_value($params, PARAM_TYPE);
            switch ($type) {
                case PARAM_PROVIDER:
                    $provider_id = safe_get_value($params, PARAM_PROVIDER);
                    /** @var api_default $provider */
                    $provider = Default_Dune_Plugin::$providers->get($provider_id);
                    if (!empty($provider)) {
                        $str_value = "$provider_id@";
                        switch ($provider->getType()) {
                            case PROVIDER_TYPE_PIN:
                                $str_value = sprintf('%s@%s',
                                    $provider_id,
                                    safe_get_value($params, MACRO_PASSWORD));
                                break;

                            case PROVIDER_TYPE_LOGIN:
                                $str_value = sprintf('%s@%s:%s',
                                    $provider_id,
                                    safe_get_value($params, MACRO_LOGIN),
                                    safe_get_value($params, MACRO_PASSWORD));
                                break;
                            case 'edem':
                                // the type, not the id: the mirrored Edem providers have other ids.
                                // A custom subdomain goes first ('subdomain:ottkey'), as api_edem imports it
                                $ottkey = safe_get_value($params, MACRO_OTTKEY);
                                $subdomain = safe_get_value($params, MACRO_SUBDOMAIN);
                                if (!empty($subdomain) && $subdomain !== $provider->getConfigValue(CONFIG_SUBDOMAIN)) {
                                    $ottkey = "$subdomain:$ottkey";
                                }
                                $str_value = sprintf('%s@%s|%s',
                                    $provider_id,
                                    $ottkey,
                                    safe_get_value($params, MACRO_VPORTAL));
                                break;
                            default:
                        }
                    }

                    break;
                case PARAM_LINK:
                    $str_value = safe_get_value($params, PARAM_URI);
                    break;
                default:
            }

            if (!empty($str_value)) {
                $list_playlists .= $str_value . PHP_EOL;
            }
        }

        if (empty($list_playlists)) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_empty_export_list'), $this->make_back_action());
        }

        $folder_screen = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
        $path = $folder_screen->{PARAM_FILEPATH} . '/' . $folder_screen->{Starnet_Folder_Screen::PARAM_ADD_PARAMS};
        if (@file_put_contents($path, $list_playlists) === false) {
            hd_debug_print("Can't write the export file: $path");
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_copy'), $this->make_back_action());
        }
        return $this->make_back_action();
    }

    /**
     * @param string $uri
     * @param string $type
     * @param string $name
     * @param string $detect_id
     * @param string $pl_type
     * @return array action that shows the dialog with the focus on the new playlist
     * @throws Exception
     */
    protected function add_playlist($uri, $type, $name, $detect_id, $pl_type)
    {
        $file_path = $uri;
        $params = array();
        if ($type === PARAM_FILE) {
            // a file on a network share is stored with its share and a smb:// or nfs:// uri
            $params = Default_Dune_Plugin::make_file_playlist_params($file_path);
            $uri = $params[PARAM_URI];
        }

        $playlist_id = Hashed_Array::hash($uri);
        if ($this->plugin->is_playlist_entry_exist($playlist_id)) {
            hd_debug_print("already exist: $playlist_id", true);
            throw new Exception(TR::load('err_file_exist'));
        }

        hd_debug_print("Adding new playlist: $uri");

        $params[PARAM_TYPE] = $type;
        $params[PARAM_URI] = $uri;
        $params[PARAM_PLAYLIST_TYPE] = $pl_type;

        if ($type === PARAM_FILE) {
            // the current path of the file: the share is mounted, or smbclient makes a local copy (Android TV)
            $file_path = Default_Dune_Plugin::get_playlist_file_path($params);
            if ($file_path === false) {
                throw new Exception(TR::load('err_mount') . " $uri");
            }
        }

        $tmp_file = get_temp_path($playlist_id);
        HD::fetch_playlist($type === PARAM_FILE ? $file_path : $uri, $tmp_file, $type === PARAM_FILE);
        HD::check_m3u_file($tmp_file, $uri, true);

        $post_action = $this->make_back_action($playlist_id);
        if ($pl_type === CONTROL_PLAYLIST_IPTV && $detect_id === CONTROL_DETECT_ID) {
            hd_debug_print("Detect playlist id: $detect_id");
            $detect_info = $this->plugin->collect_detect_info($tmp_file);
            hd_debug_print($detect_info);
            $post_action = Action_Factory::show_title_dialog(TR::t('information'), $detect_info, $post_action);
        }
        $params[PARAM_ID_MAPPER] = $detect_id;

        $parser = new M3uParser();
        $parser->setPlaylistFile($tmp_file, true);
        $pl_header = $parser->parseHeader(false);
        hd_debug_print('Playlist info: ' . $pl_header);
        // the downloaded copy was needed only for the header and the id detection
        safe_unlink($tmp_file);

        $saved_source = new Hashed_Array();
        foreach ($pl_header->getEpgSources() as $url) {
            $item = array();
            $hash = Hashed_Array::hash($url);
            hd_debug_print("playlist source: ($hash) $url", true);

            $item[PARAM_HASH] = $hash;
            $item[PARAM_TYPE] = PARAM_LINK;
            $item[PARAM_NAME] = basename($url);
            $item[PARAM_URI] = $url;
            $item[PARAM_CACHE] = XMLTV_CACHE_AUTO;
            $saved_source->put($hash, $item);
        }

        if (empty($name)) {
            $pl_tag = $pl_header->getEntryTag(TAG_PLAYLIST);
            if ($pl_tag !== null) {
                $pl_name = $pl_tag->getTagValue();
                $name = empty($pl_name) ? $name : $pl_name;
            }

            if (empty($name)) {
                if (($pos = strpos($uri, '?')) !== false) {
                    $uri = substr($uri, 0, $pos);
                }
                $name = basename($uri);
            }
        }
        $params[PARAM_NAME] = $name;

        $this->plugin->set_playlist_parameters($playlist_id, $params);

        $new_db = $this->plugin->create_playlist_settings_db($playlist_id);
        $query = '';
        foreach ($saved_source as $key => $value) {
            $col = Sql_Wrapper::sql_make_list_from_keys($value);
            $val = Sql_Wrapper::sql_make_list_from_values($value);
            $query .= sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO,
                Dune_Default_Sqlite_Engine::PLAYLIST_XMLTV_TABLE, $col, $val);
            $query .= sprintf(Sql_Wrapper::INSERT_OR_IGNORE_INTO,
                Dune_Default_Sqlite_Engine::SELECTED_XMLTV_TABLE, COLUMN_HASH, Sql_Wrapper::sql_quote($key));
        }
        $new_db->exec_transaction($query);

        return $post_action;
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * The screen has no folder, it only handles the playlists dialogs
     *
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        return array();
    }
}
