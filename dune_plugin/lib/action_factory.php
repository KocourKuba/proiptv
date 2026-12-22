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

class Action_Factory
{
    const DEF_DLG_WIDTH = 1300;
    const SMALL_DLG_WIDTH = 850;
    const MAX_DLG_WIDTH = 1800;

    /**
     * @param string|null $media_url_str
     * @param string|null $caption
     * @param string|null $id
     * @param int|null $sel_id
     * @param array|null $post_action
     * @param bool $keep_osd_context
     * @return array
     */
    public static function open_folder($media_url_str = null, $caption = null, $id = null, $sel_id = null, $post_action = null, $keep_osd_context = false)
    {
        $action = array(
            GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
            GuiAction::data => array(
                PluginOpenFolderActionData::media_url => $media_url_str,
                PluginOpenFolderActionData::caption => $caption
            )
        );

        if (!is_null($id))
            $action[GuiAction::data][PluginOpenFolderActionData::id] = $id;

        if (!is_null($sel_id))
            $action[GuiAction::data][PluginOpenFolderActionData::sel_id] = $sel_id;

        if (!is_null($post_action))
            $action[GuiAction::data][PluginOpenFolderActionData::post_action] = $post_action;

        if ($keep_osd_context)
            $action[GuiAction::data][PluginOpenFolderActionData::keep_osd_context] = $keep_osd_context;

        return $action;
    }

    /**
     * @param MediaURL|string|null $media_url
     * @return array
     */
    public static function tv_play($media_url = null)
    {
        $action = array(GuiAction::handler_string_id => PLUGIN_TV_PLAY_ACTION_ID);

        if (is_null($media_url))
            return $action;

        if (is_string($media_url)) {
            $action[GuiAction::params] = array('selected_media_url' => $media_url);
        } else if (is_object($media_url)) {
            $action[GuiAction::data] = array(
                PluginTvPlayActionData::initial_group_id => isset($media_url->{PARAM_GROUP_ID}) ? $media_url->{PARAM_GROUP_ID} : null,
                PluginTvPlayActionData::initial_channel_id => isset($media_url->{PARAM_CHANNEL_ID}) ? $media_url->{PARAM_CHANNEL_ID} : null,
                PluginTvPlayActionData::initial_is_favorite => isset($media_url->{PARAM_IS_FAVORITE}) && $media_url->{PARAM_IS_FAVORITE},
                PluginTvPlayActionData::initial_archive_tm => isset($media_url->{PARAM_ARCHIVE_TM}) ? (int)$media_url->{PARAM_ARCHIVE_TM} : -1,
            );
        }

        return $action;
    }

    /**
     * @param array|null $vod_info
     * @return array
     */
    public static function vod_play($vod_info = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_VOD_PLAY_ACTION_ID,
            GuiAction::data => array(PluginVodPlayActionData::vod_info => $vod_info)
        );
    }

    /**
     * @param bool $fatal
     * @param string $title
     * @param string|null $msg_lines
     * @return array
     */
    public static function show_error($fatal, $title, $msg_lines = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_SHOW_ERROR_ACTION_ID,
            GuiAction::caption => null,
            GuiAction::data => array(
                PluginShowErrorActionData::fatal => $fatal,
                PluginShowErrorActionData::title => $title,
                PluginShowErrorActionData::msg_lines => $msg_lines
            ),
            GuiAction::params => null
        );
    }

    /**
     * @return array
     */
    public static function close_dialog()
    {
        return self::close_dialog_and_run(null);
    }

    /**
     * @param array|null $post_action
     * @return array
     */
    public static function close_dialog_and_run($post_action)
    {
        return array(
            GuiAction::handler_string_id => CLOSE_DIALOG_AND_RUN_ACTION_ID,
            GuiAction::caption => null,
            GuiAction::data => array(CloseDialogAndRunActionData::post_action => $post_action),
            GuiAction::params => null
        );
    }

    /**
     * @param string $title
     * @param array|string|null $multiline
     * @param array|null $post_action
     * @param int $preferred_width
     * @param array $attrs
     * @return array
     */
    public static function show_title_dialog($title, $multiline, $post_action = null, $preferred_width = self::SMALL_DLG_WIDTH, $attrs = array())
    {
        $defs = array();

        if ($preferred_width === 0) {
            $preferred_width = (int)mb_strlen($title, 'UTF-8') * 40;
            $lines = is_array($multiline) ? $multiline : explode("\n", $multiline);
            foreach ($lines as $line) {
                $px = mb_strlen($line, 'UTF-8') * 40;
                if ($px > $preferred_width) {
                    $preferred_width = (int)$px;
                }
            }
        }

        $text = is_array($multiline) ? implode("\n", $multiline) : $multiline;

        Control_Factory::add_multiline_label($defs, '', $text, 15);
        Control_Factory::add_custom_close_dialog_and_apply_button($defs, 'close_button', TR::t('ok'),
            Control_Factory::DLG_BUTTON_WIDTH, $post_action);

        return self::show_dialog($defs, $title, $preferred_width, false, $attrs);
    }

    /**
     * @param array &$defs
     * @param string $title
     * @param int $preferred_width
     * @param bool $close_by_return
     * @param array $attrs
     * @return array
     */
    public static function show_dialog($defs, $title, $preferred_width = self::DEF_DLG_WIDTH, $close_by_return = true, $attrs = array())
    {
        $initial_sel_ndx = isset($attrs['initial_sel_ndx']) ? $attrs['initial_sel_ndx'] : -1;
        $actions = isset($attrs['actions']) ? $attrs['actions'] : null;
        $timer = isset($attrs['timer']) ? $attrs['timer'] : null;
        $min_item_title_width = isset($attrs['min_item_title_width']) ? $attrs['min_item_title_width'] : 0;
        $max_height = isset($attrs['max_height']) ? $attrs['max_height'] : 0;
        $dialog_params = isset($attrs['dialog_params']) ? $attrs['dialog_params'] : array();

        return array(
            GuiAction::handler_string_id => SHOW_DIALOG_ACTION_ID,
            GuiAction::caption => null,
            GuiAction::data => array(
                ShowDialogActionData::title => $title,
                ShowDialogActionData::defs => $defs,
                ShowDialogActionData::close_by_return => $close_by_return,
                ShowDialogActionData::preferred_width => $preferred_width,
                ShowDialogActionData::max_height => $max_height,
                ShowDialogActionData::min_item_title_width => $min_item_title_width,
                ShowDialogActionData::initial_sel_ndx => $initial_sel_ndx,
                ShowDialogActionData::actions => $actions,
                ShowDialogActionData::timer => $timer,
                ShowDialogActionData::params => $dialog_params
            ),
            GuiAction::params => null
        );
    }

    /**
     * Confirmation dialog
     *
     * @param string $title
     * @param User_Input_Handler $handler
     * @param string $action
     * @param array|string|null $multiline
     * @param int $preferred_width
     * @param array|null $add_params
     * @param array $attrs
     * @return array
     */
    public static function show_confirmation_dialog($title, $handler, $action, $multiline = null, $preferred_width = 0, $add_params = null, $attrs = array())
    {
        $defs = array();

        if ($multiline !== null) {
            Control_Factory::add_multiline_label($defs, '', $multiline, 15);
        }

        Control_Factory::add_close_dialog_and_apply_button($defs, $handler, $action, TR::t('yes'), $add_params);
        Control_Factory::add_close_dialog_button($defs, TR::t('no'));

        return self::show_dialog($defs, $title, $preferred_width, false, $attrs);
    }

    /**
     * @param int $status
     * @return array
     */
    public static function status($status)
    {
        return array(
            GuiAction::handler_string_id => STATUS_ACTION_ID,
            GuiAction::caption => null,
            GuiAction::data => array(StatusActionData::status => $status),
            GuiAction::params => null
        );
    }

    /**
     * Items the plugin adds to a menu of the shell (e.g. the popup menu of the top menu strip)
     *
     * @param array $menu_items
     * @return array
     */
    public static function add_menu_items($menu_items)
    {
        return array(
            GuiAction::handler_string_id => ADD_MENU_ITEMS_ACTION_ID,
            GuiAction::data => array(AddMenuItemsActionData::menu_items => $menu_items)
        );
    }

    /**
     * @param array $menu_items
     * @param int $sel_ndx
     * @return array
     */
    public static function show_popup_menu($menu_items, $sel_ndx = 0)
    {
        return array(
            GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
            GuiAction::data => array(
                ShowPopupMenuActionData::menu_items => $menu_items,
                ShowPopupMenuActionData::selected_menu_item_index => $sel_ndx
            )
        );
    }

    /**
     * @param array $range
     * @param bool $need_refresh
     * @param int $sel_ndx
     * @return array
     */
    public static function update_regular_folder($range, $need_refresh = false, $sel_ndx = -1)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_FOLDER_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateFolderActionData::range => $range,
                PluginUpdateFolderActionData::need_refresh => $need_refresh,
                PluginUpdateFolderActionData::sel_ndx => (int)$sel_ndx
            )
        );
    }

    /**
     * @param array &$defs
     * @param array $post_action
     * @param int $initial_sel_ndx
     * @return array
     */
    public static function reset_controls($defs, $post_action = null, $initial_sel_ndx = -1)
    {
        return array(
            GuiAction::handler_string_id => RESET_CONTROLS_ACTION_ID,
            GuiAction::data => array(
                ResetControlsActionData::defs => $defs,
                ResetControlsActionData::initial_sel_ndx => $initial_sel_ndx,
                ResetControlsActionData::post_action => $post_action
            )
        );
    }

    /**
     * Call default action that previously bind by system on selected event
     *
     * @param string $event
     * @param array $post_action
     * @return array
     */
    public static function run_default($event, $post_action = null)
    {
        return array(
            GuiAction::handler_string_id => RUN_DEFAULT_ACTION_ID,
            GuiAction::data => array(
                RunDefaultActionData::event => $event,
                RunDefaultActionData::post_action => $post_action,
                ),
            );
    }

    /**
     * @param int|null $erase_count
     * @param string|null $elements
     * @param array|null $post_action
     * @return array
     */
    public static function replace_path($erase_count = null, $elements = null, $post_action = null)
    {
        if ($erase_count === null) {
            return $post_action;
        }

        return array(
            GuiAction::handler_string_id => PLUGIN_REPLACE_PATH_ACTION_ID,
            GuiAction::data => array(
                PluginReplacePathActionData::erase_count => $erase_count,
                PluginReplacePathActionData::elements => $elements,
                PluginReplacePathActionData::post_action => $post_action
            )
        );
    }

    /**
     * @param array $actions
     * @param int $timer
     * @param array|null $post_action
     * @return array
     */
    public static function change_behaviour($actions, $timer = 0, $post_action = null)
    {
        return array(
            GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
            GuiAction::data => array(
                ChangeBehaviourActionData::actions => $actions,
                ChangeBehaviourActionData::timer => self::timer($timer),
                ChangeBehaviourActionData::post_action => $post_action
            )
        );
    }

    /**
     * Change components of the GComps screen shown
     *
     * @param array $change_defs # ChangeGCompDef list
     * @param array|null $post_action
     * @param int $num_steps # steps of the transition animation, 0 - default
     * @param string|null $sel_state # selection state of the screen the firmware gives back when the screen is reloaded
     * @return array
     */
    public static function change_gcomps($change_defs, $post_action = null, $num_steps = 0, $sel_state = null)
    {
        $data = array(
            ChangeGCompsActionData::change_defs => $change_defs,
            ChangeGCompsActionData::num_steps => $num_steps,
            ChangeGCompsActionData::post_action => $post_action,
        );

        if (!is_null($sel_state)) {
            $data[ChangeGCompsActionData::sel_state] = $sel_state;
        }

        return array(
            GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID,
            GuiAction::data => $data,
        );
    }

    /**
     * @param array $items
     * @param array $checked_ids
     * @param string $id
     * @param string $caption
     * @param string $icon_url
     * @param string $group_id
     * @param array|null $params
     * @return void
     */
    public static function add_gui_item(&$items, &$checked_ids, $id, $caption, $icon_url = null, $group_id = null, $params = null)
    {
        $checked_ids[] = $id;
        $item = array(GuiItem::id => $id, GuiItem::caption => $caption);
        if ($icon_url) {
            $item[GuiItem::icon_url] = $icon_url;
        }

        if (isset($group_id)) {
            $item[GuiItem::group_id] = $group_id;
        }

        if (defined('GuiItem::params') && $params) {
            $item[GuiItem::params] = $params;
        }

        $items[] = $item;
    }

    /**
     * @param string $config_id
     * @param string $title
     * @param array $all_items
     * @param array $checked_ids
     * @param array|null $groups
     * @param array|null $options
     * @param array|null $close_item_params
     * @param string $sel_id
     * @param array|null $post_action
     * @return array|null
     */
    public static function edit_list_config($config_id, $title, $all_items, $checked_ids = null, $groups = null,
                                            $options = null, $close_item_params = null, $sel_id = null, $post_action = null)
    {
        if (!defined('EditListConfigActionData::config_id')) {
            return null;
        }

        $arr = array(
            EditListConfigActionData::config_id => $config_id,
            EditListConfigActionData::title => $title,
            EditListConfigActionData::all_items => $all_items,
            EditListConfigActionData::post_action => $post_action,
        );

        if (!is_null($checked_ids)) {
            $arr[EditListConfigActionData::checked_ids] = $checked_ids;
        }

        if (!is_null($groups)) {
            $arr[EditListConfigActionData::groups] = $groups;
        }

        if (!is_null($options)) {
            $arr[EditListConfigActionData::options] = $options;
        }

        if (!is_null($sel_id)) {
            $arr[EditListConfigActionData::sel_id] = $sel_id;
        }

        if (defined('EditListConfigActionData::close_item_params') && !is_null($close_item_params)) {
            // r24
            $arr[EditListConfigActionData::close_item_params] = $close_item_params;
        }

        return array(GuiAction::handler_string_id => EDIT_LIST_CONFIG_ACTION_ID, GuiAction::data => $arr);
    }

    /**
     * @param int $delay_ms
     * @param bool $reset_on_keypress
     * @param bool $clear_on_keypress
     * @return array
     */
    public static function timer($delay_ms, $reset_on_keypress = false, $clear_on_keypress = false)
    {
        $arr = array(GuiTimerDef::delay_ms => $delay_ms);
        if ($reset_on_keypress) {
            $arr[GuiTimerDef::reset_on_keypress] = true;
        }
        if ($clear_on_keypress) {
            $arr[GuiTimerDef::clear_on_keypress] = true;
        }
        return $arr;
    }

    /**
     * @param string $url
     * @param array|null $post_action
     * @return array
     */
    public static function launch_media_url($url, $post_action = null)
    {
        return array(
            GuiAction::handler_string_id => LAUNCH_MEDIA_URL_ACTION_ID,
            GuiAction::data => array(
                LaunchMediaUrlActionData::url => $url,
                LaunchMediaUrlActionData::post_action => $post_action
            )
        );
    }

    /**
     * @param array|null $post_action
     * @return array
     */
    public static function close_and_run($post_action = null)
    {
        return array(
            GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
            GuiAction::caption => null,
            GuiAction::data => array(CloseAndRunActionData::post_action => $post_action,),
            GuiAction::params => null
        );
    }

    /**
     * @param array|null $post_action
     * @return array
     */
    public static function show_main_screen($post_action = null)
    {
        return array(
            GuiAction::handler_string_id => SHOW_MAIN_SCREEN_ACTION_ID,
            GuiAction::data => array(ShowMainScreenActionData::post_action => $post_action)
        );
    }

    /**
     * @param array $params
     * @return array
     */
    public static function handle_user_input($params)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID,
            GuiAction::caption => null,
            GuiAction::data => null,
            GuiAction::params => $params
        );
    }

    /**
     * Used to invalidate classic folders and NewUI
     *
     * @param object $plugin_cookies
     * @param array|null $media_urls
     * @param array|null $post_action
     * @return array
     */
    public static function invalidate_all_folders($plugin_cookies, $media_urls = null, $post_action = null)
    {
        hd_debug_print(null, true);
        $media_urls = is_array($media_urls) ? $media_urls : array();
        $post_action = self::invalidate_epfs_folders($plugin_cookies, $post_action);
        return self::invalidate_folders($media_urls, $post_action, true);
    }

    /**
     * Used to invalidate only NewUI. The strip of the media libraries is rebuilt too: it depends on the active
     * playlist (its own library) and on the media libraries settings.
     *
     * A changed strip (or one left for later by a playlist switch): the TV pane is invalidated as before and the
     * shell reads the strip again (plugin_update_rows_menu, as globaltv does), see
     * Starnet_Epfs_Handler::take_vod_strip_reload_action()
     *
     * @param object $plugin_cookies
     * @param array|null $post_action
     * @return array
     */
    public static function invalidate_epfs_folders($plugin_cookies, $post_action = null)
    {
        Starnet_Epfs_Handler::refresh_epfs_file($plugin_cookies);
        $post_action = Starnet_Epfs_Handler::take_vod_strip_reload_action($plugin_cookies, $post_action);

        if (Starnet_Epfs_Handler::$enabled) {
            hd_debug_print(null, true);
            $post_action = self::invalidate_folders(array(Starnet_Epfs_Handler::$epf_id), $post_action);
        }

        return $post_action;
    }


    /**
     * Used to invalidate only classic folders
     *
     * @param array $media_urls
     * @param array|null $post_action
     * @param bool $all_except
     * @return array
     */
    public static function invalidate_folders($media_urls, $post_action = null, $all_except = false)
    {
        // the categories of a media library opened from the media libraries dialog have their own url
        // (from_libraries): it goes together with the plain url of the categories
        if (is_array($media_urls) && !empty($media_urls) && class_exists('Starnet_Vod_Libraries_Screen', false)) {
            $media_urls = Starnet_Vod_Libraries_Screen::add_from_libraries_urls($media_urls);
        }

        return array(
            GuiAction::handler_string_id => PLUGIN_INVALIDATE_FOLDERS_ACTION_ID,
            GuiAction::data => array(
                PluginInvalidateFoldersActionData::media_urls => $media_urls,
                PluginInvalidateFoldersActionData::post_action => $post_action,
                PluginInvalidateFoldersActionData::all_except => $all_except
            )
        );
    }

    /**
     * Update cached epg info
     *
     * @param string $channel_id
     * @param bool $clear
     * @param int $day_start_tm_sec
     * @param string $programs
     * @param array $post_action
     * @param bool $ext_epg_enabled
     * @return array
     */
    public static function update_epg($channel_id, $clear, $day_start_tm_sec = 0, $programs = null, $post_action = null, $ext_epg_enabled = true)
    {
        $defs = array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_EPG_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateEpgActionData::channel_id => $channel_id,
                PluginUpdateEpgActionData::clear => $clear,
                PluginUpdateEpgActionData::day_start_tm_sec => $day_start_tm_sec,
                PluginUpdateEpgActionData::programs => $programs,
                PluginUpdateEpgActionData::post_action => $post_action
            )
        );

        if (is_ext_epg_enabled()) {
            $defs[GuiAction::data][constant('PluginUpdateEpgActionData::ext_epg_enabled')] = $ext_epg_enabled;
        }
        return $defs;
    }

    /**
     * @param array $channels
     * @param array|null $post_action
     * @return array|null
     */
    public static function update_tv_info($channels, $post_action = null)
    {
        if (is_delay_load_supported()) {
            return array(
                GuiAction::handler_string_id => PLUGIN_UPDATE_TV_INFO_ACTION_ID,
                GuiAction::data => array(
                    PluginUpdateTvInfoActionData::channel_changes => $channels,
                    PluginUpdateTvInfoActionData::post_action => $post_action
                )
            );
        }

        return $post_action;
    }

    // available from r24
    /**
     * @param string $title
     * @param array|string $ext
     * @param bool $is_dir
     * @param bool $check_writeable
     * @param bool $with_fav
     * @param array|null $post_action
     * @param bool $with_network_folders r25+: show saved network folders
     * @param bool $with_network_browser r25+: allow browsing the network
     * @param string|null $new_folder_default_name r25+: default name for a folder created from the dialog
     * @param int $details_width width in pixels of the details pane (icon and name of the selected item) on the right,
     *                           0 hides it: the pane always shows the firmware folder icon and cuts long names
     * @return array|null
     */
    public static function choose_file($title, $ext, $is_dir = false, $check_writeable = false, $with_fav = false, $post_action = null,
                                       $with_network_folders = false, $with_network_browser = false, $new_folder_default_name = null,
                                       $details_width = 0)
    {
        if (!is_choose_file_supported()) {
            return null;
        }

        $ui_params = array(
            FileChooserUiParams::with_favorite_folders => $with_fav,
            FileChooserUiParams::details_width => $details_width,
            FileChooserUiParams::dialog_title => $title);

        // r25+ fields, absent in r24 dune_api.php
        if (defined('FileChooserUiParams::with_network_folders')) {
            // the app on Android TV can not mount network shares: the chooser returns them, but they
            // resolve to an internal /$smb://... url. With smbclient (r25+) smb folders are copied by the plugin
            if (is_limited_apk() && !smb_tree::is_smbclient_access()) {
                $with_network_folders = false;
                $with_network_browser = false;
            }
            $ui_params[FileChooserUiParams::with_network_folders] = $with_network_folders;
            $ui_params[FileChooserUiParams::with_network_browser] = $with_network_browser;
            if ($new_folder_default_name !== null) {
                $ui_params[FileChooserUiParams::new_folder_default_name] = $new_folder_default_name;
            }
        }

        return array(
            GuiAction::handler_string_id => CHOOSE_FILE_ACTION_ID,
            GuiAction::data => array(
                ChooseFileActionData::filter => array(
                    FileChooserFilter::file_type_dir => $is_dir,
                    FileChooserFilter::file_extensions => $ext,
                    FileChooserFilter::check_writable => $check_writeable),
                ChooseFileActionData::ui_params => $ui_params,
                ChooseFileActionData::post_action => $post_action,
            )
        );
    }

    // available from r25
    /**
     * Ask the firmware to turn an url returned by choose_file (network_folder_id://, smb://, nfs-tcp://, ...)
     * into a file system path, mounting the share when needed.
     * The post_action gets the result in user_input, read it with get_fs_ctl_resolved_path().
     *
     * @param string $url
     * @param array $post_action
     * @param bool $try_mount
     * @return array|null null if the firmware has no fs_ctl action
     */
    public static function fs_ctl_resolve_url($url, $post_action, $try_mount = true)
    {
        if (!is_fs_ctl_supported()) {
            return null;
        }

        return array(
            GuiAction::handler_string_id => FS_CTL_ACTION_ID,
            GuiAction::data => array(
                FsCtlActionData::cmd => array(
                    FsCmdDef::kind => FS_CMD_RESOLVE_URL,
                    FsCmdDef::specific_def => array(
                        FsResolveUrlDef::url => $url,
                        FsResolveUrlDef::try_mount_if_needed => $try_mount)),
                FsCtlActionData::post_action => $post_action,
            )
        );
    }

    /**
     * Second step after choose_file: returns the action resolving the chosen url when the firmware
     * has to do it (network locations, r25+). When the url is local or nothing was chosen returns null;
     * then take the path from choose_file_url_to_path().
     *
     * @param object $user_input user_input of the choose_file post_action
     * @param array $post_action called with the fs_ctl result, read it with get_fs_ctl_resolved_path()
     * @return array|null
     */
    public static function resolve_chosen_file($user_input, $post_action)
    {
        $url = get_choose_file_url($user_input);
        if ($url === null || choose_file_url_to_path($url) !== null) {
            return null;
        }

        return self::fs_ctl_resolve_url($url, $post_action);
    }

    /**
     * @param array &$comps
     * @param string $image_url
     * @param int $x
     * @param int $y
     * @param int $image_width
     * @param int $image_height
     * @return void
     */
    public static function add_osd_image(&$comps, $image_url, $x, $y, $image_width = 0, $image_height = 0)
    {
        $comps[] = array(
            PluginOsdComponent::image_url => $image_url,
            PluginOsdComponent::x => $x,
            PluginOsdComponent::y => $y,
            PluginOsdComponent::image_width => $image_width,
            PluginOsdComponent::image_height => $image_height
        );
    }

    /**
     * @param array &$comps
     * @param string $text
     * @param int $x
     * @param int $y
     * @param string $text_font_size
     * @param string $text_color
     * @param bool $text_halo
     * @return void
     */
    public static function add_osd_text(&$comps, $text, $x, $y, $text_font_size = PLUGIN_FONT_NORMAL, $text_color = DEF_LABEL_TEXT_COLOR_WHITE, $text_halo = false)
    {
        $comps[] = array(
            PluginOsdComponent::text => $text,
            PluginOsdComponent::x => $x,
            PluginOsdComponent::y => $y,
            PluginOsdComponent::text_font_size => $text_font_size,
            PluginOsdComponent::text_color => $text_color,
            PluginOsdComponent::text_halo => $text_halo
        );
    }

    /**
     * @param array $comps
     * @param array $post_action
     * @return array
     */
    public static function update_osd($comps, $post_action = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_OSD_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateOsdActionData::components => $comps,
                PluginUpdateOsdActionData::post_action => $post_action
            )
        );
    }

    /**
     * @param array|null $settings
     * @param bool $reboot
     * @param bool $restart_gui
     * @param array|null $post_action
     * @return array
     */
    public static function change_settings($settings, $reboot, $restart_gui, $post_action = null)
    {
        return array(
            GuiAction::handler_string_id => CHANGE_SETTINGS_ACTION_ID,
            GuiAction::data => array(
                ChangeSettingsActionData::settings => $settings,
                ChangeSettingsActionData::reboot => $reboot,
                ChangeSettingsActionData::restart_gui => $restart_gui,
                ChangeSettingsActionData::post_action => $post_action
            )
        );
    }

    /**
     * The shell reads again the top menu strips (rows_menu_config.json) and the epfs files of all plugins in the
     * current session, no restart. The same action globaltv returns after its sections are changed (r25 device)
     *
     * @param bool $sync_epfs
     * @param array|null $post_action
     * @return array
     */
    public static function reread_all_epfs($sync_epfs = true, $post_action = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_EPF_MAPPING_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateEpfMappingActionData::epf_id => null,
                PluginUpdateEpfMappingActionData::mapped_plugin_name => null,
                PluginUpdateEpfMappingActionData::sync_epfs => $sync_epfs,
                PluginUpdateEpfMappingActionData::post_action => $post_action,
            )
        );
    }

    /**
     * The shell reads the top menu strips (rows_menu_config.json) again, the epfs files are not touched. globaltv
     * returns it after its favorites pane is invalidated (r25 device). reload_topmenu is r24+, older firmware
     * ignores the field
     *
     * @param array|null $post_action
     * @return array
     */
    public static function update_rows_menu($post_action = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_MENU_ACTION_ID,
            GuiAction::data => array(
                'reload_topmenu' => true,
                PluginUpdateRowsMenuActionData::post_action => $post_action,
            )
        );
    }

    /**
     * @param bool $reboot
     * @return array
     */
    public static function restart($reboot = false)
    {
        return array(
            GuiAction::handler_string_id => CHANGE_SETTINGS_ACTION_ID,
            GuiAction::data => array(
                ChangeSettingsActionData::reboot => $reboot,
                ChangeSettingsActionData::restart_gui => true,
                ChangeSettingsActionData::post_action => null
            )
        );
    }

    /**
     * @param array|null $post_action
     * @return array
     */
    public static function clear_rows_info_cache($post_action = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateRowsInfoActionData::clear_cache => true,
                PluginUpdateRowsInfoActionData::post_action => $post_action
            )
        );
    }

    /**
     * @param string $folder_key
     * @param string $item_id
     * @param array $info_defs
     * @param string|null $bg_url
     * @param string|null $nl_bg_url
     * @param string|null $mask_url
     * @param array $playback_urls
     * @param array|null $post_action
     * @param bool $bg_poster_mode
     * @return array
     */
    public static function update_rows_info($folder_key, $item_id, $info_defs,
                                            $bg_url = null, $nl_bg_url = null, $mask_url = null, $playback_urls = array(), $post_action = null,
                                            $bg_poster_mode = false)
    {
        $info = array(
            PluginRowsInfo::folder_key => $folder_key,
            PluginRowsInfo::item_id => $item_id,
            PluginRowsInfo::info_defs => $info_defs,
            PluginRowsInfo::bg_url => $bg_url,
            PluginRowsInfo::nl_bg_url => $nl_bg_url,
            PluginRowsInfo::mask_url => $mask_url,
            PluginRowsInfo::playback_urls => $playback_urls
        );
        if ($bg_poster_mode) {
            $info[PluginRowsInfo::bg_poster_mode] = true;
        }

        return array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateRowsInfoActionData::info => $info,
                PluginUpdateRowsInfoActionData::post_action => $post_action
            )
        );
    }

    /**
     * @param array|null $post_action
     * @return array
     */
    public static function refresh_entry_points($post_action = null)
    {
        return array(
            GuiAction::handler_string_id => PLUGIN_REFRESH_ENTRY_POINTS_ACTION_ID,
            GuiAction::data => array(
                PluginRefreshEntryPointsActionData::post_action => $post_action
            ),
        );
    }

    /**
     * @param array $actions
     * @return array
     */
    public static function composite($actions)
    {
        return array(
            GuiAction::handler_string_id => COMPOSITE_ACTION_ID,
            GuiAction::data => array(CompositeActionData::actions => $actions),
        );
    }
}
