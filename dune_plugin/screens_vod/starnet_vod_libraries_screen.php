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
 * Media libraries of all playlists that have VOD. The selected one is opened in its own VOD context,
 * the active TV playlist is not changed.
 * The blue key sets which media libraries are shown and in what order (PARAM_VOD_LIBRARIES_VIEW).
 * The popup menu searches a movie in the media libraries selected there, with the external search mechanism.
 */
class Starnet_Vod_Libraries_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'vod_libraries';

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

    /**
     * The search dialog is opened from the catalog of the TV section (NewUI): the found movies keep the rows view.
     * The text field of the dialog sends no params, so the origin is kept here until the search runs
     *
     * @var bool
     */
    protected $search_from_rows = false;

    ///////////////////////////////////////////////////////////////////////

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        $open = User_Input_Handler_Registry::create_action($this, ACTION_OPEN_FOLDER);

        $actions[GUI_EVENT_KEY_ENTER] = $open;
        $actions[GUI_EVENT_KEY_PLAY] = $open;
        $actions[GUI_EVENT_KEY_D_BLUE] = User_Input_Handler_Registry::create_action($this, self::ACTION_SHOW_SETUP,
            TR::t('vod_libraries_setup'));
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);
        $actions[GUI_EVENT_KEY_RETURN] = Action_Factory::close_and_run();

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        // these actions read and write the plugin parameters: a fresh php process needs the plugin db
        $this->plugin->init_plugin();

        if ($user_input->control_id === self::ACTION_SHOW_SETUP) {
            return $this->show_setup(safe_get_value($user_input, PARAM_FROM_TV, 0));
        }

        if ($user_input->control_id === self::ACTION_SHOW_SETUP_APPLY) {
            $this->apply_setup();
            $post_action = safe_get_value($user_input, PARAM_FROM_TV, 0)
                ? null
                : $this->invalidate_current_folder(MediaURL::decode(static::ID), $plugin_cookies, 0);

            // the strip of the TV pane shows these media libraries (the own one first), invalidate_epfs_folders()
            // rebuilds it and the shell reads it again at once
            return Action_Factory::invalidate_epfs_folders($plugin_cookies, $post_action);
        }

        if ($user_input->control_id === GUI_EVENT_KEY_POPUP_MENU) {
            return $this->create_popup_menu();
        }

        if ($user_input->control_id === ACTION_SHOW_SEARCH_DLG) {
            $this->search_from_rows = (bool)safe_get_value($user_input, PARAM_FROM_TV, 0);
            return $this->show_search_dlg();
        }

        if ($user_input->control_id === ACTION_NEW_SEARCH) {
            return $this->run_search($user_input);
        }

        if ($user_input->control_id === self::ACTION_OPEN_EPF_LIBRARY) {
            return $this->open_epf_library($user_input, $plugin_cookies);
        }

        if ($user_input->control_id === self::ACTION_LOAD_EPF_LIBRARY) {
            return $this->on_load_library_timer($user_input, $plugin_cookies);
        }

        if ($user_input->control_id === GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE) {
            if ($this->get_epf_library_id($user_input) === null) {
                return null;
            }

            // the hint of the media library epfs has no info: the empty panel keeps the screen from dimming
            return Action_Factory::update_rows_info(
                (string)safe_get_value($user_input, 'folder_key', ''),
                safe_get_value($user_input, 'item_id'), array());
        }

        if (!isset($user_input->selected_media_url)) {
            return null;
        }

        $selected_media_url = MediaURL::decode($user_input->selected_media_url);
        $playlist_id = safe_get_value($selected_media_url, PARAM_PLAYLIST_ID);
        if (empty($playlist_id)) {
            return null;
        }

        if ($user_input->control_id !== ACTION_OPEN_FOLDER) {
            return null;
        }

        hd_debug_print("Open media library of playlist: $playlist_id");

        // the media libraries screen is a classic entry: its media library is shown by the classic screens
        $this->plugin->set_vod_rows_mode(false);

        return self::make_open_library_action($this->plugin, $playlist_id,
            safe_get_value($selected_media_url, PARAM_NAME));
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
     * @return array
     */
    public static function make_open_library_action($plugin, $playlist_id, $caption)
    {
        $selected = $plugin->select_vod_playlist($playlist_id);
        $fetched = $selected && $plugin->vod->fetchVodCategories();

        if (!$selected || !$fetched) {
            return $selected
                ? Action_Factory::show_title_dialog(TR::t('err_load_vod'), Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST))
                : Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
        }

        // the category list url gets the playlist of the selected VOD context
        return Action_Factory::open_folder(Starnet_Vod_Category_List_Screen::make_group_media_url_str(VOD_GROUP_ID),
            $caption);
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
     * @return array|null
     */
    protected function show_setup($from_tv = 0)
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
                array(PARAM_FROM_TV => $from_tv)));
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
     * Popup menu of the media libraries: the search of a movie in the selected media libraries
     *
     * @return array
     */
    protected function create_popup_menu()
    {
        $menu_items = array();
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
            ACTION_SHOW_SEARCH_DLG, TR::t('vod_search_libraries'), 'search.png');

        return Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * Standard search dialog, the movie is searched in the media libraries selected in the show settings
     *
     * @return array
     */
    protected function show_search_dlg()
    {
        $defs = array();
        // the query typed last time, so the same search does not have to be typed again
        Control_Factory::add_text_field($defs, $this, ACTION_NEW_SEARCH, '',
            $this->plugin->get_parameter(PARAM_LAST_VOD_SEARCH, ''),
            false, false, true, true, Control_Factory::DLG_MAX_CONTROLS_WIDTH, false, true);
        Control_Factory::add_vgap($defs, 500);

        return Action_Factory::show_dialog($defs, TR::t('search'));
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function run_search($user_input)
    {
        $search_string = trim((string)safe_get_value($user_input, ACTION_NEW_SEARCH, ''));
        if ($search_string === '') {
            // the search dialog stays open: the user can correct the query
            return null;
        }

        // the next search dialog starts with this query
        $this->plugin->set_parameter(PARAM_LAST_VOD_SEARCH, $search_string);

        // only the media libraries selected in the show settings, in the shown order
        $playlist_ids = array();
        foreach (self::get_view_config($this->plugin) as $playlist_id => $shown) {
            if ($shown) {
                $playlist_ids[] = (string)$playlist_id;
            }
        }

        if (empty($playlist_ids)) {
            return Action_Factory::close_dialog_and_run(
                Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_no_vod_libraries')));
        }

        return Action_Factory::close_dialog_and_run(
            self::make_search_action($this->plugin, $search_string, $playlist_ids, $this->search_from_rows));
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
     * @return array
     */
    public static function make_search_action($plugin, $search_string, $playlist_ids, $rows = false)
    {
        // a classic entry (the menu of the media libraries screen): its movie lists keep the classic view
        $plugin->set_vod_rows_mode($rows && is_r25_or_higher());

        return Starnet_Vod_Merged_Search_Screen::make_search_action($plugin, $search_string, $playlist_ids);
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
        hd_debug_print(null, true);

        $sel_sticker = Control_Factory::create_sticker(get_image_path('star_small.png'), -55, -2);

        $items = array();
        foreach (self::get_view_config($this->plugin) as $playlist_id => $shown) {
            if (!$shown) continue;

            $playlist_id = (string)$playlist_id;
            $info = self::get_library_info($this->plugin, $playlist_id);
            $title = $info[PARAM_NAME];
            $icon_file = $info['icon'];
            $vod_type = $info[PARAM_TYPE];
            $starred = $playlist_id === $this->plugin->get_active_playlist_id();
            $items[] = array(
                PluginRegularFolderItem::media_url => MediaURL::encode(array(
                    PARAM_SCREEN_ID => static::ID,
                    PARAM_PLAYLIST_ID => $playlist_id,
                    PARAM_NAME => $title,
                )),
                PluginRegularFolderItem::caption => $title,
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::item_sticker => ($starred ? $sel_sticker : null),
                    ViewItemParams::icon_path => $icon_file,
                    ViewItemParams::item_detailed_icon_path => $icon_file,
                    ViewItemParams::item_detailed_info => "$title||$vod_type",
                ),
            );
        }

        hd_debug_print('Media libraries: ' . count($items));
        return $items;
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_LIST_1X11_INFO,
        VIEW_LIST_2X11_SMALL_INFO,
        VIEW_LIST_3X11_NO_INFO,
    );
}
