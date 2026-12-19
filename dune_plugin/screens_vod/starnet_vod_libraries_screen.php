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
require_once 'lib/list_utils.php';

/**
 * Media libraries of all playlists that have VOD, shown as a dialog like the playlists (Starnet_Edit_Playlists_Screen):
 * the media libraries are buttons, OK on one opens it in its own VOD context, the active TV playlist is not changed;
 * a check mark marks the media library of the active playlist. The blue key sets which media libraries are shown and
 * in what order (PARAM_VOD_LIBRARIES_VIEW). The popup menu shows the search history dialog of the media libraries
 * (Starnet_Vod_Merged_Search_History_Screen), a movie is searched in the media libraries selected there, with the
 * external search mechanism. P+/P- turn the pages, UP/DOWN past the first or the last row of a page turn it too.
 * The screen has no folder of its own: it is the handler of the dialog and of the media library epfs of the strip.
 */
class Starnet_Vod_Libraries_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'vod_libraries';

    const ACTION_SHOW_DIALOG = 'show_libraries_dialog';
    const ACTION_SHOW_SETUP = 'libraries_show_setup';
    const ACTION_SHOW_SETUP_APPLY = 'libraries_show_setup_apply';
    // the tile of the media library epfs until its catalog rows are built
    const ACTION_OPEN_EPF_LIBRARY = 'open_epf_library';
    // the timer of the media library epfs loads the catalog automatically
    const ACTION_LOAD_EPF_LIBRARY = 'load_epf_library';
    // the actions of the media library epfs carry the id of their epfs: the shell does not send the folder of
    // the epfs with the timer event, and the loading dialog has no folder at all
    const PARAM_VOD_EPF_ID = 'vod_epf_id';
    const SHOW_SETUP_CONFIG_ID = 'proiptv_vod_libraries';
    // the loading window is shown for this time before the catalog is built inside its next tick
    const LOAD_TICK_MS = 300;
    // the setup is opened from the dialog: the dialog is shown again when the setup is closed
    const PARAM_FROM_DIALOG = 'from_dialog';
    // the media library is opened from the dialog: RETURN from its categories shows the dialog again on it
    const PARAM_FROM_LIBRARIES = 'from_libraries';
    // the dialog is opened from the media libraries category of the classic TV screen
    const PARAM_FROM_TV_GROUPS = 'from_tv_groups';

    // control name of a media library button: prefix and index of the media library in the shown list
    const CONTROL_LIBRARY = 'lib_item_';
    // control name of the setup button of a list where every media library is hidden
    const CONTROL_SETUP = 'lib_setup';

    // the media libraries are shown by pages, so the list does not scroll and the hints of the keys are always seen
    const LIBRARIES_PER_PAGE = 10;

    /**
     * @var bool the dialog is on the screen: an action that comes back to it rebuilds it instead of showing a new one
     */
    protected $dlg_open = false;

    /**
     * @var array|null shown media libraries of the dialog: list of [PARAM_PLAYLIST_ID, PARAM_NAME, 'icon']. Built when
     *      the dialog is shown: finding the playlists with VOD creates the provider of every playlist (~4 ms each on
     *      a Dune4K), it must not be done again for every key of the dialog
     */
    protected $libraries = null;

    /**
     * @var bool the dialog is opened from the media libraries category of the classic TV screen: RETURN from the
     *      opened media library comes back to the category list, not to the dialog
     */
    protected $from_tv_groups = false;

    /**
     * Action that shows the media libraries dialog
     *
     * @param string|null $playlist_id the focused media library, the one of the active playlist if none is given
     * @param bool $from_tv_groups opened from the media libraries category of the classic TV screen
     * @return array|null
     */
    public static function make_show_dialog_action($playlist_id = null, $from_tv_groups = false)
    {
        $params = array();
        if (!empty($playlist_id)) {
            $params[PARAM_PLAYLIST_ID] = $playlist_id;
        }
        if ($from_tv_groups) {
            $params[self::PARAM_FROM_TV_GROUPS] = 1;
        }

        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW_DIALOG, null,
            empty($params) ? null : $params);
    }

    /**
     * The classic TV screen shows the media libraries category instead of the media library one: 'show all media
     * libraries' is on and the media libraries dialog has another media library than the one of the active playlist
     *
     * @param Default_Dune_Plugin $plugin
     * @return bool
     */
    public static function has_tv_libraries_group($plugin)
    {
        if (!$plugin->get_bool_parameter(PARAM_TV_SHOW_ALL_LIBRARIES, false)) {
            return false;
        }

        // the same list as get_search_playlist_ids() (a library missing in the saved view is shown), but it stops at
        // the first one: finding VOD creates the provider of the playlist (~4 ms each on a Dune4K), the category list
        // asks it every time it is built
        $saved = json_decode($plugin->get_parameter(PARAM_VOD_LIBRARIES_VIEW, ''), true);
        $active_id = (string)$plugin->get_active_playlist_id();
        foreach ($plugin->get_all_playlists_ids() as $playlist_id) {
            $playlist_id = (string)$playlist_id;
            if ($playlist_id === $active_id || (is_array($saved) && isset($saved[$playlist_id]) && !$saved[$playlist_id])) {
                continue;
            }

            if ($plugin->has_playlist_vod($playlist_id)) {
                return true;
            }
        }

        return false;
    }

    ///////////////////////////////////////////////////////////////////////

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

        // these actions read and write the plugin parameters: a fresh php process needs the plugin db
        $this->plugin->init_plugin();

        $control_id = $user_input->control_id;

        if (strpos($control_id, self::CONTROL_LIBRARY) === 0) {
            return $this->open_library($this->get_library_id((int)substr($control_id, strlen(self::CONTROL_LIBRARY))));
        }

        switch ($control_id) {
            case self::ACTION_SHOW_DIALOG:
                // RETURN from a media library opened here brings its id: the focus goes back to it
                $this->dlg_open = false;
                $this->libraries = null;
                $this->from_tv_groups = (bool)safe_get_value($user_input, self::PARAM_FROM_TV_GROUPS, 0);
                $playlist_id = safe_get_value($user_input, PARAM_PLAYLIST_ID);
                $idx = $this->get_library_idx($playlist_id);
                if ($idx < 0) {
                    $idx = $this->get_library_idx($this->plugin->get_active_playlist_id());
                }
                return $this->show_libraries_dialog($idx);

            case GUI_EVENT_KEY_RETURN:
            case GUI_EVENT_KEY_TOP_MENU:
                return $this->close_dialog_and_run(null);

            case self::CONTROL_SETUP:
                // the setup of a list where every media library is hidden: the dialog is closed while it is open
                return $this->show_setup_from_dialog();

            case GUI_EVENT_KEY_D_BLUE:
                return $this->show_setup_from_dialog();

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                // the keys in the actions map of a dialog replace its own navigation: the plugin moves the focus,
                // past the first or the last row of a page it turns the page
                $idx = $this->get_selected_idx($user_input);
                if ($idx === null) {
                    return null;
                }

                $new_idx = $idx + ($control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                if ($new_idx < 0 || $new_idx >= count($this->get_libraries())) {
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

                $count = count($this->get_libraries());
                $new_page = (int)floor($idx / self::LIBRARIES_PER_PAGE) + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                if ($new_page < 0 || $new_page >= self::get_pages_count($count)) {
                    // no page before the first or after the last one: the focus goes to the first or the last row
                    $edge_idx = $new_page < 0 ? 0 : $count - 1;
                    return $edge_idx === $idx ? null : $this->reset_dialog_focus($edge_idx);
                }

                // the focus keeps its row, the last media library when the last page is shorter
                return $this->reset_dialog_focus(
                    min($new_page * self::LIBRARIES_PER_PAGE + $idx % self::LIBRARIES_PER_PAGE, $count - 1));

            case self::ACTION_SHOW_SETUP:
                return $this->show_setup(safe_get_value($user_input, PARAM_FROM_TV, 0));

            case self::ACTION_SHOW_SETUP_APPLY:
                $this->apply_setup();
                $this->libraries = null;
                // the setup opened from the dialog shows it again, the one of the TV pane comes back to the pane
                $from_dialog = (bool)safe_get_value($user_input, self::PARAM_FROM_DIALOG, 0);
                $post_action = $from_dialog ? self::make_show_dialog_action(null, $this->from_tv_groups) : null;
                if ($from_dialog && $this->from_tv_groups) {
                    // the shown media libraries decide between the media library and the media libraries category
                    $post_action = Action_Factory::invalidate_folders(array(Starnet_Tv_Groups_Screen::ID), $post_action);
                }

                // the strip of the TV pane shows these media libraries (the own one first), invalidate_epfs_folders()
                // rebuilds it and the shell reads it again at once
                return Action_Factory::invalidate_epfs_folders($plugin_cookies, $post_action);

            case GUI_EVENT_KEY_POPUP_MENU:
                return $this->create_popup_menu();

            case ACTION_SHOW_SEARCH_DLG:
                // from the catalog of the TV section (NewUI) the found movies keep the rows view; from the media
                // libraries dialog the search history dialog takes its place
                $from_tv = (bool)safe_get_value($user_input, PARAM_FROM_TV, 0);
                $action = Starnet_Vod_Merged_Search_History_Screen::make_show_libraries_history_action($from_tv);
                return $from_tv ? $action : $this->close_dialog_and_run($action);
        }

        if ($control_id === self::ACTION_OPEN_EPF_LIBRARY) {
            return $this->open_epf_library($user_input, $plugin_cookies);
        }

        if ($control_id === self::ACTION_LOAD_EPF_LIBRARY) {
            return $this->on_load_library_timer($user_input, $plugin_cookies);
        }

        if ($control_id === GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE) {
            if ($this->get_epf_library_id($user_input) === null) {
                return null;
            }

            // the hint of the media library epfs has no info: the empty panel keeps the screen from dimming
            return Action_Factory::update_rows_info(
                (string)safe_get_value($user_input, 'folder_key', ''),
                safe_get_value($user_input, 'item_id'), array());
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    /// the dialog

    /**
     * Shows the dialog with the focus on the media library, or rebuilds it if it is on the screen
     *
     * @param int $idx index of the media library, -1 - the first one
     * @return array
     */
    protected function show_libraries_dialog($idx)
    {
        $count = count($this->get_libraries());
        $idx = max(0, min((int)$idx, $count - 1));
        $page = (int)floor($idx / self::LIBRARIES_PER_PAGE);
        $sel_ndx = $idx - $page * self::LIBRARIES_PER_PAGE;

        if ($this->dlg_open) {
            return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $sel_ndx);
        }

        $this->dlg_open = true;
        $keys = array(
            GUI_EVENT_KEY_RETURN => GUI_EVENT_KEY_RETURN,
            GUI_EVENT_KEY_TOP_MENU => GUI_EVENT_KEY_TOP_MENU,
            GUI_EVENT_KEY_POPUP_MENU => GUI_EVENT_KEY_POPUP_MENU,
            GUI_EVENT_KEY_D_BLUE => GUI_EVENT_KEY_D_BLUE,
            GUI_EVENT_KEY_UP => GUI_EVENT_KEY_UP,
            GUI_EVENT_KEY_DOWN => GUI_EVENT_KEY_DOWN,
            GUI_EVENT_KEY_P_PLUS => GUI_EVENT_KEY_P_PLUS,
            GUI_EVENT_KEY_P_MINUS => GUI_EVENT_KEY_P_MINUS,
        );
        $actions = array();
        foreach ($keys as $key => $action_id) {
            $actions[$key] = User_Input_Handler_Registry::create_action($this, $action_id);
        }

        return Action_Factory::show_dialog($this->get_dialog_defs($page), TR::t('plugin_vod_libraries'), 0, false,
            array(
                'initial_sel_ndx' => $sel_ndx,
                'actions' => $actions,
                'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT,
            )
        );
    }

    /**
     * Sets the page of the media library again with the focus on it
     *
     * @param int $idx index of the media library
     * @return array
     */
    protected function reset_dialog_focus($idx)
    {
        $page = (int)floor($idx / self::LIBRARIES_PER_PAGE);
        return Action_Factory::reset_controls($this->get_dialog_defs($page), null, $idx - $page * self::LIBRARIES_PER_PAGE);
    }

    /**
     * @param array|null $post_action
     * @return array
     */
    protected function close_dialog_and_run($post_action)
    {
        $this->dlg_open = false;
        return Action_Factory::close_dialog_and_run($post_action);
    }

    /**
     * Buttons of a page of the dialog: the shown media libraries of the page, the hints of the keys below; when every
     * media library is hidden, only the button of the setup
     *
     * @param int $page
     * @return array
     */
    protected function get_dialog_defs($page = 0)
    {
        $libraries = $this->get_libraries();
        $count = count($libraries);
        $pages = self::get_pages_count($count);
        $page = max(0, min($page, $pages - 1));

        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        if ($count === 0) {
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_SETUP,
                Starnet_Vod_Search_Screen::make_button_caption(TR::t('vod_libraries_setup'), get_image_path('settings.png')),
                null, Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
            return $defs;
        }

        $active_id = $this->plugin->get_active_playlist_id();
        foreach (array_slice($libraries, $page * self::LIBRARIES_PER_PAGE, self::LIBRARIES_PER_PAGE, true) as $idx => $library) {
            $icon = $library['icon'];
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_LIBRARY . $idx,
                Starnet_Vod_Search_Screen::make_button_caption(htmlspecialchars($library[PARAM_NAME], ENT_QUOTES, 'UTF-8'),
                    empty($icon) ? null : htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'), array(),
                    $library[PARAM_PLAYLIST_ID] === $active_id),
                null, Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH, Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT);
        }

        // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
        $missing = 0;
        if ($pages > 1) {
            $missing = self::LIBRARIES_PER_PAGE - min(self::LIBRARIES_PER_PAGE, $count - $page * self::LIBRARIES_PER_PAGE);
        }
        Control_Factory::add_vgap($defs, 20 + $missing * Starnet_Vod_Search_Screen::DLG_ROW_STEP);
        Control_Factory::add_smart_label($defs, Starnet_Vod_Search_Screen::make_key_hints(array(
            array(Starnet_Vod_Search_Screen::KEY_BLUE_ICON, get_image_path('settings.png'), null),
        ), $page, $pages));

        return $defs;
    }

    /**
     * OK on a media library: it is opened, the dialog is closed; an error is shown over the dialog
     *
     * @param string|null $playlist_id
     * @return array|null
     */
    protected function open_library($playlist_id)
    {
        if ($playlist_id === null) {
            return null;
        }

        hd_debug_print("Open media library of playlist: $playlist_id");

        // the media libraries dialog is a classic entry: its media library is shown by the classic screens
        $this->plugin->set_vod_rows_mode(false);
        $info = self::get_library_info($this->plugin, $playlist_id);
        // from the TV category list RETURN from the media library comes back to the list, otherwise to the dialog
        $action = self::make_open_library_action($this->plugin, $playlist_id, $info[PARAM_NAME], !$this->from_tv_groups, true);
        if (safe_get_value($action, GuiAction::handler_string_id) === PLUGIN_OPEN_FOLDER_ACTION_ID) {
            return $this->close_dialog_and_run($action);
        }

        return $action;
    }

    /**
     * The setup of the shown media libraries from the dialog: the dialog is closed, the end of the setup shows it again
     *
     * @return array|null
     */
    protected function show_setup_from_dialog()
    {
        $action = $this->show_setup(0, true);
        return $action === null ? null : $this->close_dialog_and_run($action);
    }

    /**
     * @param int $count number of the shown media libraries
     * @return int
     */
    private static function get_pages_count($count)
    {
        return max(1, (int)ceil($count / self::LIBRARIES_PER_PAGE));
    }

    /**
     * Index of the focused media library in the shown list
     *
     * @param object $user_input
     * @return int|null
     */
    protected function get_selected_idx($user_input)
    {
        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_LIBRARY) !== 0) {
            return null;
        }

        return (int)substr($control_id, strlen(self::CONTROL_LIBRARY));
    }

    /**
     * @param int $idx
     * @return string|null
     */
    protected function get_library_id($idx)
    {
        $libraries = $this->get_libraries();
        return isset($libraries[$idx]) ? $libraries[$idx][PARAM_PLAYLIST_ID] : null;
    }

    /**
     * @param string|null $playlist_id
     * @return int -1 if the media library is not shown
     */
    protected function get_library_idx($playlist_id)
    {
        if (empty($playlist_id)) {
            return -1;
        }

        foreach ($this->get_libraries() as $idx => $library) {
            if ($library[PARAM_PLAYLIST_ID] === (string)$playlist_id) {
                return $idx;
            }
        }

        return -1;
    }

    /**
     * Shown media libraries of the dialog, built once for the shown dialog
     *
     * @return array list of [PARAM_PLAYLIST_ID, PARAM_NAME, 'icon']
     */
    protected function get_libraries()
    {
        if ($this->libraries === null) {
            $this->libraries = array();
            foreach (self::get_search_playlist_ids($this->plugin) as $playlist_id) {
                $info = self::get_library_info($this->plugin, $playlist_id);
                $this->libraries[] = array(
                    PARAM_PLAYLIST_ID => $playlist_id,
                    PARAM_NAME => $info[PARAM_NAME],
                    'icon' => $info['icon'],
                );
            }
        }

        return $this->libraries;
    }

    /**
     * The shell runs the timer of the media library epfs: the catalog is loaded automatically. The first tick only
     * shows the loading window, the next one builds the catalog while it is open and closes it with the catalog,
     * or with the error dialog when the load failed. Once per boot and library, so the return from the catalog
     * (BACK) keeps the hint
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function on_load_library_timer($user_input, &$plugin_cookies)
    {
        // the tick of the loading window, it knows its epfs from the params and has no folder context
        $started = safe_get_value($user_input, 'started', 0);
        $epf_id = $this->get_epf_library_id($user_input);
        if ($epf_id === null || Starnet_Epfs_Handler::is_vod_epf_opened($epf_id)) {
            if ($started) {
                hd_debug_print('the media library epfs is already opened or unknown, close the loading window', true);
            }

            // the loading window must never hang: close it when there is nothing to load
            return $started ? Action_Factory::close_dialog() : null;
        }

        if (!$started) {
            hd_debug_print("load the media library epfs by timer: $epf_id", true);
            $info = self::get_library_info($this->plugin, Default_Dune_Plugin::get_vod_epf_playlist_id($epf_id));

            $load = User_Input_Handler_Registry::create_screen_action(static::ID,
                self::ACTION_LOAD_EPF_LIBRARY, null, array(
                    self::PARAM_VOD_EPF_ID => $epf_id,
                    'started' => 1,
                ));
            if (empty($load)) {
                // without its timer action the window cannot be closed from inside: close it at once
                return Action_Factory::close_dialog();
            }

            $defs = array();
            Control_Factory::add_multiline_label($defs, '', TR::load('vod_library_loading_now'), 12);
            $attrs = array(
                'timer' => Action_Factory::timer(self::LOAD_TICK_MS),
                'actions' => array(GUI_EVENT_TIMER => $load),
                'dialog_params' => array('frame_style' => DIALOG_FRAME_STYLE_DEFAULT),
            );

            return Action_Factory::show_dialog($defs, $info[PARAM_NAME], Action_Factory::DEF_DLG_WIDTH, false, $attrs);
        }

        // the loading window is closed by the post action whatever the load ends with: the catalog, or the error
        // dialog of a provider that did not answer. An exception must not leave the window on the screen either,
        // so it is turned into the same error dialog
        try {
            $post_action = $this->open_epf_library($user_input, $plugin_cookies);
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
            $post_action = Action_Factory::show_title_dialog(TR::t('err_load_vod'), $ex->getMessage());
        }

        return Action_Factory::close_dialog_and_run($post_action);
    }

    /**
     * Loads the catalog of the media library epfs: asked by the timer of the hint stub, and at once by ENTER on it.
     *
     * The media library epfs is the catalog itself (see Starnet_Epfs_Handler::update_vod_epfs()); the hint stub is
     * written for a library whose catalog is not built yet: at the start of the shell only the catalog of the active
     * playlist is built, another one is built here. It is saved as the epfs of the library and the shell is asked to
     * read the epfs files again (Action_Factory::reread_all_epfs()): the catalog takes the place of the hint in the
     * strip (r25 device: no restart, no crash). Without the saved catalog it opens as an ordinary folder.
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function open_epf_library($user_input, &$plugin_cookies)
    {
        $epf_id = $this->get_epf_library_id($user_input);
        if ($epf_id === null) {
            return null;
        }

        $playlist_id = Default_Dune_Plugin::get_vod_epf_playlist_id($epf_id);
        // the timer and ENTER open the catalog once per boot and library: BACK must keep the hint, see
        // is_vod_epf_opened(). Marked before the load, so a dead provider is asked once per session instead of
        // retrying on every timer tick; ENTER asks it again
        Starnet_Epfs_Handler::mark_vod_epf_opened($epf_id);
        hd_debug_print("open the media library from the epfs: $playlist_id", true);

        $this->plugin->set_vod_rows_mode(true);
        $info = self::get_library_info($this->plugin, $playlist_id);
        $action = self::make_open_library_action($this->plugin, $playlist_id, $info[PARAM_NAME]);

        // the categories are loaded now: the catalog is saved as the epfs of the library and the shell reads the
        // epfs files again, the catalog takes the place of the hint in the strip (r25+, the strip is there).
        // Without the catalog file the catalog opens as an ordinary folder
        if (safe_get_value($action, GuiAction::handler_string_id) === PLUGIN_OPEN_FOLDER_ACTION_ID
            && Starnet_Epfs_Handler::store_vod_epf_catalog($playlist_id, $plugin_cookies)) {
            if (is_r25_or_higher()) {
                hd_debug_print("the catalog of $playlist_id replaces its hint in the strip", true);
                return Action_Factory::reread_all_epfs(true);
            }
        }

        return $action;
    }

    /**
     * Id of the media library epfs the input belongs to: the actions of the epfs and of the loading window carry
     * it in the params, the key events of the shell send it as the media url of the folder or in the folder key
     * '<plugin>:<url>'
     *
     * @param object $user_input
     * @return string|null
     */
    protected function get_epf_library_id($user_input)
    {
        $epf_id = (string)safe_get_value($user_input, self::PARAM_VOD_EPF_ID, '');
        if (!is_null(Default_Dune_Plugin::get_vod_epf_playlist_id($epf_id))) {
            return $epf_id;
        }

        foreach (array('parent_media_url', 'folder_key') as $key) {
            $url_str = (string)safe_get_value($user_input, $key, '');
            $pos = strpos($url_str, ':');
            if ($pos !== false) {
                $url_str = substr($url_str, $pos + 1);
            }

            if (!is_null(Default_Dune_Plugin::get_vod_epf_playlist_id($url_str))) {
                return $url_str;
            }
        }

        return null;
    }

    /**
     * Opens the media library of the playlist: the VOD context of that playlist is selected, so its VOD screens
     * are loaded on top of it. Used by the media libraries screen and by the top row of the NewUI TV pane.
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $playlist_id
     * @param string $caption
     * @param bool $from_dialog opened from the media libraries dialog: RETURN from the categories shows it again
     * @param bool $in_dialog the action is run by the media libraries dialog, it is closed before the folder opens
     * @return array
     */
    public static function make_open_library_action($plugin, $playlist_id, $caption, $from_dialog = false, $in_dialog = false)
    {
        $selected = $plugin->select_vod_playlist($playlist_id);
        $fetched = $selected && $plugin->vod->fetchVodCategories();

        if (!$selected) {
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
        }

        if (!$fetched) {
            // the library needs the one-time code: it is asked and the library is opened again
            $auth_action = $plugin->vod->get_auth_action(
                Starnet_Vod_Auth_Dialog::make_open_library_post_action($playlist_id, $caption, $from_dialog, $in_dialog));
            if (!is_null($auth_action)) {
                return $auth_action;
            }

            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST));
        }

        // the category list url gets the playlist of the selected VOD context
        $media_url_str = Starnet_Vod_Category_List_Screen::make_group_media_url_str(VOD_GROUP_ID);
        if ($from_dialog) {
            $media_url = MediaURL::decode($media_url_str);
            $media_url->{self::PARAM_FROM_LIBRARIES} = 1;
            $media_url_str = $media_url->get_media_url_string();
        }

        return Action_Factory::open_folder($media_url_str, $caption);
    }

    /**
     * The categories opened from the dialog have from_libraries in the url (make_open_library_action()): it is added
     * for every url of the categories, so invalidate_folders() reaches them as well
     *
     * @param array $media_urls
     * @return array
     */
    public static function add_from_libraries_urls($media_urls)
    {
        $added = array();
        foreach ($media_urls as $url_str) {
            if (!is_string($url_str) || strpos($url_str, Starnet_Vod_Category_List_Screen::ID) === false) {
                continue;
            }

            $media_url = MediaURL::decode($url_str);
            if ($media_url->{PARAM_SCREEN_ID} !== Starnet_Vod_Category_List_Screen::ID
                || isset($media_url->{self::PARAM_FROM_LIBRARIES})) {
                continue;
            }

            $media_url->{self::PARAM_FROM_LIBRARIES} = 1;
            $added[] = $media_url->get_media_url_string();
        }

        return empty($added) ? $media_urls : array_values(array_unique(array_merge($media_urls, $added)));
    }

    /**
     * Playlists that have VOD, in the order of the playlists
     *
     * @param Default_Dune_Plugin $plugin
     * @return string[]
     */
    public static function get_vod_playlists_ids($plugin)
    {
        $ids = array();
        foreach ($plugin->get_all_playlists_ids() as $playlist_id) {
            if ($plugin->has_playlist_vod($playlist_id)) {
                $ids[] = $playlist_id;
            }
        }

        return $ids;
    }

    /**
     * Media libraries in the shown order: playlist id => 1 shown, 0 hidden.
     * The saved order first, a media library that is not saved yet (a new playlist) is shown at the end;
     * the saved ones that have no VOD anymore are dropped
     *
     * @param Default_Dune_Plugin $plugin
     * @return array
     */
    public static function get_view_config($plugin)
    {
        // the epfs handler needs the same list without loading the VOD screens, see
        // Default_Dune_Plugin::get_vod_libraries_view_config()
        return $plugin->get_vod_libraries_view_config();
    }

    /**
     * List of all media libraries: the shown ones are checked, the order can be changed
     *
     * @param int $from_tv the dialog is opened from the top row of the TV pane
     * @param bool $from_dialog the setup is opened from the media libraries dialog: its end shows the dialog again
     * @return array|null
     */
    protected function show_setup($from_tv = 0, $from_dialog = false)
    {
        $cfg = self::get_view_config($this->plugin);
        if (empty($cfg)) {
            return null;
        }

        $all_items = array();
        $all_ids = array();
        $checked_ids = array();
        foreach ($cfg as $playlist_id => $shown) {
            $playlist_id = (string)$playlist_id;
            $info = self::get_library_info($this->plugin, $playlist_id);
            Action_Factory::add_gui_item($all_items, $all_ids, $playlist_id, $info[PARAM_NAME], $info['icon']);
            if ($shown) {
                $checked_ids[] = $playlist_id;
            }
        }

        List_Utils::write_config_file(self::SHOW_SETUP_CONFIG_ID, $cfg);

        return Action_Factory::edit_list_config(self::SHOW_SETUP_CONFIG_ID, TR::t('vod_libraries_setup'),
            $all_items, $checked_ids,
            null, null, null, null,
            User_Input_Handler_Registry::create_action($this, self::ACTION_SHOW_SETUP_APPLY, null,
                array(PARAM_FROM_TV => $from_tv, self::PARAM_FROM_DIALOG => $from_dialog ? 1 : 0)));
    }

    /**
     * The list is closed: the order and the shown media libraries are saved as one plugin parameter
     *
     * @return void
     */
    protected function apply_setup()
    {
        $edited = List_Utils::read_config_file(self::SHOW_SETUP_CONFIG_ID);
        safe_unlink(List_Utils::config_file_path(self::SHOW_SETUP_CONFIG_ID));
        if (empty($edited)) {
            // the list was not changed
            return;
        }

        $cfg = array();
        $current = self::get_view_config($this->plugin);
        foreach ($edited as $playlist_id => $shown) {
            $playlist_id = (string)$playlist_id;
            if (isset($current[$playlist_id])) {
                $cfg[$playlist_id] = $shown ? 1 : 0;
            }
        }

        // a media library missing in the edited list keeps its place at the end
        foreach ($current as $playlist_id => $shown) {
            if (!isset($cfg[(string)$playlist_id])) {
                $cfg[(string)$playlist_id] = $shown;
            }
        }

        hd_debug_print('Media libraries view: ' . json_encode($cfg));
        $this->plugin->set_parameter(PARAM_VOD_LIBRARIES_VIEW, json_encode($cfg));
    }

    /**
     * Popup menu of the media libraries: the search of a movie in the selected media libraries, then the action of
     * the blue key
     *
     * @return array
     */
    protected function create_popup_menu()
    {
        $other_items = array();
        $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_SHOW_SEARCH_DLG, TR::t('vod_search_libraries'), 'search.png');

        $key_items = array();
        $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
            GUI_EVENT_KEY_D_BLUE, TR::t('vod_libraries_setup'), Starnet_Vod_Search_Screen::KEY_BLUE_ICON);

        return Action_Factory::show_popup_menu(Control_Factory::compose_popup_menu($other_items, $key_items));
    }

    /**
     * Media libraries the search asks: the ones selected in the show settings, in the shown order
     *
     * @param Default_Dune_Plugin $plugin
     * @return string[]
     */
    public static function get_search_playlist_ids($plugin)
    {
        $playlist_ids = array();
        foreach (self::get_view_config($plugin) as $playlist_id => $shown) {
            if ($shown) {
                $playlist_ids[] = (string)$playlist_id;
            }
        }

        return $playlist_ids;
    }

    /**
     * Search in the media libraries with the mechanism of the external search: the libraries are asked one by one
     * in a progress dialog with a timer, so the user input handler returns in time
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $search_string plain string or json encoded array with title and original_title
     * @param string[] $playlist_ids
     * @param bool $rows the search is started from the catalog of the TV section or by Play in apps with NewUI on:
     *                   the found movies are shown in the rows view
     * @param array|null $back_action run by OK of the 'Nothing found' and error dialogs
     * @return array
     */
    public static function make_search_action($plugin, $search_string, $playlist_ids, $rows = false, $back_action = null)
    {
        // a classic entry (the menu of the media libraries screen): its movie lists keep the classic view
        $plugin->set_vod_rows_mode($rows && is_r25_or_higher());

        return Starnet_Vod_Merged_Search_Screen::make_search_action($plugin, $search_string, $playlist_ids, $back_action);
    }

    /**
     * Title, icon and VOD type of the media library of the playlist
     *
     * @param Default_Dune_Plugin $plugin
     * @param string $playlist_id
     * @return array PARAM_NAME, 'icon', PARAM_TYPE
     */
    public static function get_library_info($plugin, $playlist_id)
    {
        $params = $plugin->get_playlist_parameters($playlist_id);
        $title = safe_get_value($params, PARAM_NAME, '');
        if (empty($title)) {
            $title = $playlist_id;
        }

        $provider = $plugin->get_provider($playlist_id);
        if (is_null($provider)) {
            $icon_file = VOD_GROUP_ICON;
            $vod_type = TR::load('plugin_vod_type_m3u');
        } else {
            if ($title !== $provider->getName()) {
                $title .= " ({$provider->getName()})";
            }
            $icon_file = $provider->getLogo();
            $vod_type = Default_Dune_Plugin::is_provider_m3u_vod($provider)
                ? TR::load('plugin_vod_type_m3u')
                : TR::load('plugin_vod_type_json');
        }

        return array(PARAM_NAME => $title, 'icon' => $icon_file, PARAM_TYPE => $vod_type);
    }

    /**
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        return array();
    }
}
