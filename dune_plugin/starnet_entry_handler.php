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

require_once 'lib/mediaurl.php';
require_once 'lib/user_input_handler_registry.php';
require_once 'lib/list_utils.php';

class Starnet_Entry_Handler implements User_Input_Handler
{
    const ID = 'entry';

    const ACTION_PLUGIN_ENTRY = 'plugin_entry';
    const ACTION_LAUNCH = 'launch';
    const ACTION_LAUNCH_VOD_LIBRARIES = 'launch_vod_libraries';
    const ACTION_AUTO_RESUME = 'auto_resume';
    const ACTION_UPDATE_EPFS = 'update_epfs';
    const ACTION_INSTALL = 'install';
    const ACTION_UNINSTALL = 'uninstall';
    const ACTION_CONTINUE_UNINSTALL = 'continue_uninstall';
    const ACTION_UPDATE = 'update';
    const ACTION_CONFIRM_UPDATE = 'confirm_update'; // r24+, this action coded in manifest
    const ACTION_CALL_PLUGIN_SETTINGS = 'call_plugin_setup'; // this action coded in manifest
    const ACTION_CALL_PLAYLIST_SETTINGS = 'call_playlist_settings'; // this action coded in manifest
    const ACTION_CALL_PLAYLIST_SCREEN = 'call_playlists_setup'; // this action coded in manifest
    const ACTION_CALL_BACKUP_SAVE = 'call_backup_save'; // this action coded in manifest
    const ACTION_CALL_BACKUP_RESTORE = 'call_backup_restore'; // this action coded in manifest
    const ACTION_CALL_REBOOT = 'call_reboot'; // this action coded in manifest
    const ACTION_CALL_SEND_LOG = 'call_send_log'; // this action coded in manifest
    const ACTION_CONFIRM_BACKUP_DLG = 'create_backup';
    const ACTION_EXTERNAL_SEARCH = 'external_search'; // this action coded in manifest (public_actions/vod_search)
    const ACTION_EXTERNAL_SEARCH_APPLY = 'external_search_apply';
    const ACTION_EXTERNAL_SEARCH_SELECT = 'external_search_select';
    const ACTION_EXTERNAL_SEARCH_SELECTED = 'external_search_selected';
    const ACTION_PLAY_RECENT = 'play_recent'; // an item of the watch history of the box, see Movie::get_movie_play_info()
    const ACTION_TOPMENU_POPUP = 'topmenu_popup'; // r25 NewUI, this action coded in manifest (global_actions/topmenu_popup_menu)
    const ACTION_RELOAD_VOD_LIBRARY = 'reload_vod_library'; // r25 NewUI, the popup menu of a media library in the strip
    // the folder of a backup made before an upgrade of the settings (then the plugin is entered) and from the top menu
    const ACTION_BACKUP_FOLDER_SELECTED = 'backup_folder_selected';
    const ACTION_SAVE_FOLDER_SELECTED = 'save_folder_selected';
    const ACTION_SAVE_LAST_FOLDER = 'save_last_folder';
    const ACTION_SAVE_OTHER_FOLDER = 'save_other_folder';
    const ACTION_RESTORE_FOLDER_SELECTED = 'restore_folder_selected';
    const ACTION_RESTORE_FILE = 'restore_file';
    // a backup file chosen in the folder screen itself (r22/r24: the firmware folder chooser of r25+ shows no files)
    const ACTION_RESTORE_FILE_SELECTED = 'restore_file_selected';
    const ACTION_RESTORE_OTHER_FOLDER = 'restore_other_folder';
    // the folder the backups of the restore dialog were looked up in
    const PARAM_BACKUP_FOLDER = 'backup_folder';
    // the newest backups listed in the restore dialog
    const MAX_RESTORE_ITEMS = 10;
    // proiptv_backup_<version>_<date>_<time>.zip made by Default_Dune_Plugin::do_backup_settings()
    const BACKUP_FILE_PATTERN = '/^proiptv_backup_(\d{1,2}\.\d{1,2}\.\d{3,4})_(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})\.zip$/';
    const VOD_SEARCH_CONFIG_ID = 'proiptv_vod_search';
    const OLD_LINK = "aHR0cHM6Ly9naXRodWIuY29tL0tvY291ckt1YmEvcHJvaXB0dg==";

    private $plugin;

    /**
     * The current update_epfs call may answer the update flag of the background indexing end, see
     * Epg_Manager_Xmltv::take_epfs_flag_pending()
     *
     * @var bool
     */
    private $epfs_flag_pending = false;

    /**
     * @param Default_Dune_Plugin $plugin
     */
    public function __construct(Default_Dune_Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    ///////////////////////////////////////////////////////////////////////
    // User_Input_Handler interface

    /**
     * @inheritDoc
     */
    public function get_handler_id()
    {
        return static::ID . '_handler';
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print();
        dump_input_handler($user_input, true);
        set_debug_log(safe_get_value($plugin_cookies, PARAM_COOKIE_ENABLE_DEBUG, SwitchOnOff::off));

        if (!isset($user_input->control_id)) {
            hd_debug_print('user input control id not set');
            return null;
        }

        if ($user_input->control_id === self::ACTION_PLUGIN_ENTRY
            && safe_get_value($user_input, PARAM_ACTION_ID) === self::ACTION_CONFIRM_UPDATE) {
            // The firmware takes the exec status of the returned GUI action (a bare bool can not be
            // deserialized and ends in an "application error" dialog). plugin_updater in libduneshell:
            // 0 - enabled (update proposed as usual), 1 - skipped, 2 - updated by the plugin itself,
            // anything else - logged and update proposed as usual.
            $disabled = SwitchOnOff::to_bool(safe_get_value($plugin_cookies, PARAM_COOKIE_DISABLE_UPDATE, SwitchOnOff::off));
            hd_debug_print('Confirm update, update disabled: ' . var_export($disabled, true));
            return Action_Factory::status($disabled ? 1 : 0);
        }

        if ($user_input->control_id === self::ACTION_PLUGIN_ENTRY
            && safe_get_value($user_input, PARAM_ACTION_ID) === self::ACTION_TOPMENU_POPUP) {
            return $this->get_topmenu_popup_action($user_input);
        }

        if (!is_r22_or_higher()) {
            hd_debug_print('Too old Dune HD firmware! ' . get_raw_firmware_version());
            return $this->show_old_player(TR::t('err_too_old_player'));
        }

        if (!class_exists('SQLite3')) {
            hd_debug_print('No SQLite3 support! ' . get_raw_firmware_version());
            return $this->show_old_player(TR::t('err_no_sqlite'));
        }

        // server message: on OK re-enter with the same input (the config is loaded by then, so no message again)
        $params = array();
        foreach ($user_input as $key => $value) {
            if ($key !== 'handler_id' && $key !== 'control_id') {
                $params[$key] = $value;
            }
        }
        $post_action = User_Input_Handler_Registry::create_action($this, $user_input->control_id, null, $params);
        $message_action = $this->plugin->init_providers_config($post_action);
        if ($message_action !== null) {
            return $message_action;
        }

        $this->plugin->init_desc_parser();

        switch ($user_input->control_id) {
            case self::ACTION_CALL_REBOOT:
                return Action_Factory::restart(true);

            case self::ACTION_CALL_PLUGIN_SETTINGS:
            case self::ACTION_CALL_PLAYLIST_SETTINGS:
            case self::ACTION_CALL_PLAYLIST_SCREEN:
                $this->plugin->init_plugin();
                return $this->plugin->show_protect_settings_dialog($this,
                    User_Input_Handler_Registry::create_action($this,
                        ACTION_PASSWORD_APPLY, null, array(PARAM_ACTION => $user_input->control_id)));

            case ACTION_PASSWORD_APPLY:
                return $this->handle_protect_action($user_input);

            case self::ACTION_CALL_BACKUP_SAVE:
                // the remembered folder or another one; the folder dialog at once when there is none
                // (not saved yet, a network share that is not mounted, the folder is gone or read only)
                $this->plugin->init_plugin();
                $dialog = $this->make_save_dialog($this->plugin->get_parameter(PARAM_LAST_BACKUP_FOLDER));
                return $dialog === null ? self::make_save_chooser() : $dialog;

            case self::ACTION_SAVE_OTHER_FOLDER:
                return self::make_save_chooser();

            case self::ACTION_SAVE_LAST_FOLDER:
                $this->plugin->init_plugin();
                return $this->do_save_settings($user_input->{PARAM_FILEPATH});

            case self::ACTION_SAVE_FOLDER_SELECTED:
                $this->plugin->init_plugin();
                $data = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
                return $this->do_save_settings($data->{PARAM_FILEPATH});

            case self::ACTION_CALL_BACKUP_RESTORE:
                // the backups of the remembered folder at once; the folder dialog when there is none
                // (not saved yet, a network share that is not mounted, no backups left in it)
                $this->plugin->init_plugin();
                $folder = $this->plugin->get_parameter(PARAM_LAST_BACKUP_FOLDER);
                $dialog = empty($folder) ? null : $this->make_restore_dialog($folder);
                return $dialog === null ? self::make_restore_chooser() : $dialog;

            case self::ACTION_RESTORE_OTHER_FOLDER:
                return self::make_restore_chooser();

            case self::ACTION_RESTORE_FOLDER_SELECTED:
                $this->plugin->init_plugin();
                $data = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
                $dialog = $this->make_restore_dialog($data->{PARAM_FILEPATH});
                if ($dialog === null) {
                    return Action_Factory::show_title_dialog(TR::t('setup_restore_settings'), TR::t('setup_backup_not_found'));
                }
                $this->plugin->set_parameter(PARAM_LAST_BACKUP_FOLDER, $data->{PARAM_FILEPATH});
                return $dialog;

            case self::ACTION_RESTORE_FILE:
            case self::ACTION_RESTORE_FILE_SELECTED:
                $this->plugin->init_plugin();
                if ($user_input->control_id === self::ACTION_RESTORE_FILE) {
                    $filepath = $user_input->{PARAM_FILEPATH};
                    $folder = (string)safe_get_value($user_input, self::PARAM_BACKUP_FOLDER, '');
                } else {
                    $filepath = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA})->{PARAM_FILEPATH};
                    $folder = dirname($filepath);
                }
                if (!preg_match(self::BACKUP_FILE_PATTERN, basename($filepath))) {
                    return Action_Factory::show_title_dialog(TR::t('information'), TR::t('err_bad_backup_file'));
                }
                return $this->do_restore_settings(basename($filepath), $filepath, $folder);

            case self::ACTION_CALL_SEND_LOG:
                if (!is_r22_or_higher()) {
                    return Action_Factory::show_title_dialog(TR::t('entry_send_log'), TR::t('entry_log_not_sent_too_old'));
                }

                if (!LogSeverity::$is_debug) {
                    return Action_Factory::show_title_dialog(TR::t('entry_send_log'), TR::t('entry_log_not_enabled'));
                }

                $error_msg = '';
                if (Default_Dune_Plugin::send_log_to_developer($error_msg)) {
                    $msg = TR::t('entry_log_sent__3', get_dune_model(), get_product_id(), format_datetime('Y-m-d H:i', time()));
                } else {
                    // the reason (e.g. 'HTTP error: 503 Service Unavailable') is shown too: TR::load, not a %tr% marker,
                    // because the text is glued
                    $msg = TR::load('entry_log_not_sent');
                    $reason = trim(preg_replace('/^:\s*Unable to upload log:\s*/', '', $error_msg));
                    if ($reason !== '') {
                        $msg .= "\n\n" . $reason;
                    }
                }
                return Action_Factory::show_title_dialog(TR::t('entry_send_log'), $msg);

            case ACTION_CALL_CLEAR_ALL_EPG:
                $this->plugin->init_plugin();
                if ($this->plugin->get_all_playlists_count() === 0 || !$this->plugin->init_playlist_settings_db()) break;

                Epg_Manager_Json::clear_epg_files();
                Epg_Manager_Xmltv::clear_epg_files();
                $this->plugin->reset_channels_loaded();
                $actions[] = Action_Factory::clear_rows_info_cache();
                $actions[] = Action_Factory::show_title_dialog(TR::t('information'), TR::t('entry_epg_cache_cleared'));
                return Action_Factory::composite($actions);

            case ACTION_FORCE_OPEN:
                hd_print_separator();
                hd_debug_print('FORCE LANUCH PLUGIN');
                hd_print_separator();

                if (!$this->plugin->load_channels($plugin_cookies)) {
                    $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                    $actions[] = Action_Factory::open_folder(
                        Starnet_Tv_Groups_Screen::ID,
                        $this->plugin->get_plugin_title(),
                        null,
                        null,
                        Action_Factory::show_title_dialog(TR::t('err_load_playlist'), Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST))
                    );
                    return Action_Factory::composite($actions);
                }

                hd_debug_print('action: launch open', true);
                $actions[] = Action_Factory::refresh_entry_points();
                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                $actions[] = Action_Factory::open_folder(Starnet_Tv_Groups_Screen::ID, $this->plugin->get_plugin_title());
                return Action_Factory::composite($actions);

            case self::ACTION_CONFIRM_BACKUP_DLG:
                hd_debug_print('Call select backup folder');
                $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
                    array(
                        PARAM_END_ACTION => self::ACTION_PLUGIN_ENTRY,
                        PARAM_ACTION_ID => $user_input->{PARAM_ACTION_ID},
                        PARAM_EXTENSION => 'zip',
                        Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => self::ACTION_BACKUP_FOLDER_SELECTED,
                        Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
                    )
                );
                return Starnet_Folder_Screen::make_chooser_action($media_url, TR::t('setup_backup_folder_path'));

            case self::ACTION_BACKUP_FOLDER_SELECTED:
                $data = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
                if (Default_Dune_Plugin::do_backup_settings($data->{PARAM_FILEPATH}) === false) {
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_backup'));
                }
                $this->plugin->set_parameter(PARAM_LAST_BACKUP_FOLDER, $data->{PARAM_FILEPATH});

                $actions[] = Action_Factory::show_title_dialog(TR::t('information'), TR::t('setup_copy_done'));
                $actions[] = User_Input_Handler_Registry::create_action(
                    $this,
                    self::ACTION_PLUGIN_ENTRY,
                    null,
                    array(PARAM_ACTION_ID => $data->{PARAM_ACTION_ID}, PARAM_MANDATORY_PLAYBACK => 0)
                );
                return Action_Factory::composite($actions);

            case ACTION_ITEMS_EDIT:
                // the playlists list from the popup menu of the top menu strip: ends with ACTION_RELOAD of this handler
                $this->plugin->init_plugin();
                return $this->plugin->do_edit_list_screen(static::ID, $user_input->{CONTROL_ACTION_EDIT});

            case ACTION_RELOAD:
                $first_run = isset($user_input->first_run_after_boot) || isset($user_input->restore_from_sleep);
                if ($first_run) {
                    file_put_contents(Starnet_Epfs_Handler::first_run_path(), '');
                }

                // PARAM_CLEAR_PLAYLIST: "Playlist: <name>" of the popup menu of the strip loads the playlist again
                if (!$this->plugin->load_channels($plugin_cookies, isset($user_input->{PARAM_CLEAR_PLAYLIST}))) {
                    hd_debug_print('Failed to load channels!');
                    return Action_Factory::show_title_dialog(
                        TR::t('err_load_playlist'),
                        Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST),
                        $this->open_playlist_screen()
                    );
                }
                $actions[] = Action_Factory::refresh_entry_points();
                // invalidates the epfs folders and the media libraries strip too
                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                return Action_Factory::composite($actions);

            case self::ACTION_RELOAD_VOD_LIBRARY:
                return $this->reload_vod_library($user_input, $plugin_cookies);

            case self::ACTION_CONTINUE_UNINSTALL:
                $action = HD::color_palette_restore();
                if ($action === null) break;

                hd_debug_print('Palette restored');
                return Action_Factory::show_title_dialog(TR::t('setup_settings_patch_palette'), TR::t('setup_patch_success'));

            case self::ACTION_PLAY_RECENT:
                return $this->play_recent($user_input, $plugin_cookies);

            case self::ACTION_EXTERNAL_SEARCH:
                return $this->do_external_search($user_input);

            case self::ACTION_EXTERNAL_SEARCH_APPLY:
                return $this->apply_external_search($user_input);

            case self::ACTION_EXTERNAL_SEARCH_SELECT:
                return $this->select_external_search_libraries($user_input);

            case self::ACTION_EXTERNAL_SEARCH_SELECTED:
                return $this->apply_external_search_libraries($user_input);

            case self::ACTION_PLUGIN_ENTRY:
                if (!isset($user_input->action_id)) {
                    break;
                }

                hd_debug_print("plugin_entry $user_input->action_id");

                switch ($user_input->action_id) {
                    case self::ACTION_LAUNCH:
                    case self::ACTION_AUTO_RESUME:
                        return $this->run_resume_state($user_input, $plugin_cookies);

                    case self::ACTION_LAUNCH_VOD_LIBRARIES:
                        $action = $this->check_upgrade($user_input);
                        if ($action !== null) {
                            return $action;
                        }

                        hd_print_separator();
                        hd_debug_print('LANUCH PLUGIN VOD LIBRARIES');
                        hd_print_separator();

                        $this->plugin->init_plugin();
                        if ($this->plugin->get_all_playlists_count() === 0) {
                            return Action_Factory::show_error(false, TR::t('err_no_playlists'));
                        }

                        $has_vod = false;
                        foreach ($this->plugin->get_all_playlists_ids() as $playlist_id) {
                            if ($this->plugin->has_playlist_vod($playlist_id)) {
                                $has_vod = true;
                                break;
                            }
                        }

                        if (!$has_vod) {
                            return Action_Factory::show_error(false, TR::t('err_no_vod_libraries'));
                        }

                        // every media library is loaded when it is opened, the TV playlist is not needed
                        return Starnet_Vod_Libraries_Screen::make_show_dialog_action();

                    case self::ACTION_UPDATE_EPFS:
                        $first_run = isset($user_input->first_run_after_boot) || isset($user_input->restore_from_sleep);
                        if ($first_run) {
                            file_put_contents(Starnet_Epfs_Handler::first_run_path(), '');
                        }

                        // this call may answer the update flag of the background indexing end, taken only once
                        $this->epfs_flag_pending = Epg_Manager_Xmltv::take_epfs_flag_pending();

                        // the end of background indexing with a playlist that has failed to load in this process: the
                        // playlist is not downloaded again, the error has been shown already
                        if (!$first_run && $this->plugin->is_channels_load_failed() && $this->take_indexing_done_marker()) {
                            hd_debug_print('Indexing end with a failed playlist, epfs are not updated');
                            return null;
                        }

                        if (!$this->plugin->load_channels($plugin_cookies)) {
                            hd_debug_print('Failed to load channels!');
                            // no error dialog over the screen of the user for the call at the end of indexing
                            if (!$first_run && $this->take_indexing_done_marker()) {
                                return null;
                            }

                            return Action_Factory::show_title_dialog(
                                TR::t('err_load_playlist'),
                                Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST),
                                $this->open_playlist_screen()
                            );
                        }
                        // the background xmltv indexing asks for this call at its end (update_epfs_if_needed_flag,
                        // see Epg_Manager_Xmltv::notify_indexing_done()): importing the logs invalidates the
                        // folders and the epfs, the whole update is not needed then
                        if (!$first_run) {
                            $indexing_action = $this->plugin->get_indexing_done_actions($plugin_cookies);
                            if ($indexing_action !== null) {
                                return $indexing_action;
                            }

                            // a screen timer has taken the marker before the shell came with the flag
                            if ($this->epfs_flag_pending) {
                                hd_debug_print('Indexing end already handled, epfs are up to date');
                                return null;
                            }
                        }

                        Starnet_Epfs_Handler::update_epfs_file($plugin_cookies, true);
                        return Action_Factory::refresh_entry_points();

                    case self::ACTION_INSTALL:
                    case self::ACTION_UPDATE:
                        // the shell does not call update_epfs after an install or an update
                        Starnet_Epfs_Handler::request_epfs_update();
                        break;

                    case self::ACTION_UNINSTALL:
                        Default_Archive::clear_cache();
                        // the "Media libraries" item of the shell's top menu would point to the removed plugin
                        Starnet_Epfs_Handler::remove_vod_topmenu();
                        if (!is_color_palette_patched()) break;

                        return Action_Factory::show_confirmation_dialog(
                            TR::t('setup_settings_patch_palette'),
                            $this,
                            self::ACTION_CONTINUE_UNINSTALL,
                            TR::t('setup_restore_patch')
                        );

                    default:
                        break;
                }
                break;
            default:
                break;
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * The update_epfs call came at the end of background indexing (update_epfs_if_needed_flag, see
     * Epg_Manager_Xmltv::notify_indexing_done()): its done marker is taken now, or the indexing has asked the
     * shell for this call and a screen timer has taken the marker before. Without the channels the logs are not
     * imported
     *
     * @return bool
     */
    private function take_indexing_done_marker()
    {
        return Epg_Manager_Xmltv::take_indexing_done() !== null || $this->epfs_flag_pending;
    }

    /**
     * r25 NewUI: items of the plugin for the popup menu of the top menu strip (MENU on an icon of the strip).
     * The playlist can be changed here even when the active one has no TV pane (a VOD only playlist)
     *
     * @param object $user_input
     * @return array|null
     */
    private function get_topmenu_popup_action($user_input)
    {
        $item_id = safe_get_value($user_input, 'selected_topmenu_item_id', '');
        $root_id = safe_get_value($user_input, 'topmenu_root_id', '');
        hd_debug_print("topmenu popup for: $item_id, root: $root_id", true);
        // only a media library of the "Media libraries" top menu item: the TV tab of the shell has no items of the
        // plugin (the show settings moved to the media libraries, user, 2026-12-18; the playlist choice and reload
        // are in the popup menu of the left list of the TV pane)
        $prefix = 'plugin:' . get_plugin_name() . ':';
        if (strpos($item_id, $prefix) !== 0) {
            return null;
        }

        // a media library: its reload, moved here from the popup menu of its catalog
        $vod_playlist_id = Default_Dune_Plugin::get_vod_epf_playlist_id(substr($item_id, strlen($prefix)));
        if (is_null($vod_playlist_id)) {
            return null;
        }

        // the choice of the playlist on the own media library (a VOD only playlist has no channels pane), not on a
        // media library of another playlist (user's choice)
        $this->plugin->init_plugin();
        $active_id = $this->plugin->get_active_playlist_id();
        $menu_items = array();
        if ($vod_playlist_id === (string)$active_id) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEMS_EDIT,
                TR::t('topmenu_select_edit_playlists'),
                'm3u_file.png',
                array(CONTROL_ACTION_EDIT => Starnet_Edit_Playlists_Screen::SCREEN_EDIT_PLAYLIST));
        }

        // the media libraries of the "Media libraries" top menu item: their show settings (which ones and in what
        // order), only on a media library, not on the TV tab (user, 2026-12-18). MENU on the "Media libraries" tab
        // itself does not call the plugin
        $action = User_Input_Handler_Registry::create_screen_action(Starnet_Vod_Libraries_Screen::ID,
            Starnet_Vod_Libraries_Screen::ACTION_SHOW_SETUP, TR::t('vod_libraries_setup'), array(PARAM_FROM_TV => 1));
        if (!is_null($action)) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($action,
                TR::t('vod_libraries_setup'), 'settings.png');
        }

        // the reload is the last item of the plugin (user's choice). A media library has only its own reload,
        // not the reload of the IPTV playlist
        $menu_items[] = $this->vod_library_reload_menu_item($vod_playlist_id);

        return Action_Factory::add_menu_items($menu_items);
    }

    /**
     * "Refresh media library playlist" for the own media library of the strip, the name of the media library
     * (as in the strip) for a library of another playlist
     *
     * @param string $playlist_id
     * @return array
     */
    private function vod_library_reload_menu_item($playlist_id)
    {
        if ($playlist_id === (string)$this->plugin->get_active_playlist_id()) {
            $title = TR::t('playlist_vod_reload');
        } else {
            $title = TR::t('playlist_vod_name_msg__1', Starnet_Epfs_Handler::get_vod_library_caption($playlist_id));
        }

        return User_Input_Handler_Registry::create_popup_item($this, self::ACTION_RELOAD_VOD_LIBRARY, $title,
            'refresh.png', array(PARAM_PLAYLIST_ID => $playlist_id));
    }

    /**
     * The media library of the strip is loaded again (the query cache of the playlist is cleared), its catalog is
     * saved as its epfs and the shell reads the epfs files again: the pane shows the fresh catalog
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    private function reload_vod_library($user_input, &$plugin_cookies)
    {
        $playlist_id = (string)safe_get_value($user_input, PARAM_PLAYLIST_ID, '');
        hd_debug_print("reload the media library of the strip: $playlist_id");

        $this->plugin->init_plugin();
        if ($playlist_id === '') {
            $enabled = false;
        } else if ($playlist_id === (string)$this->plugin->get_active_playlist_id()) {
            $enabled = $this->plugin->init_vod_context(true);
        } else {
            $context = $this->plugin->get_vod_context($playlist_id, true);
            $enabled = !is_null($context) && $context->enabled;
        }

        if (!$enabled) {
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
        }

        if (!Starnet_Epfs_Handler::store_vod_epf_catalog($playlist_id, $plugin_cookies)) {
            // the library needs the one-time code: it is asked and the library is reloaded then
            if ($this->plugin->select_vod_playlist($playlist_id)) {
                $auth_action = $this->plugin->vod->get_auth_action(User_Input_Handler_Registry::create_action($this,
                    self::ACTION_RELOAD_VOD_LIBRARY, null, array(PARAM_PLAYLIST_ID => $playlist_id)));
                if (!is_null($auth_action)) {
                    return $auth_action;
                }
            }

            $error = Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST);
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'),
                empty($error) ? TR::t('err_vod_not_available') : $error);
        }

        return Action_Factory::reread_all_epfs(true);
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    private function check_upgrade($user_input)
    {
        $flag = get_data_path('upgrade.flag');
        if (file_exists($flag)) {
            unlink($flag);
        } else if (!file_exists(get_data_path('common.db')) && file_exists(get_data_path('common.settings'))) {
            file_put_contents($flag, '');
            $defs = array();

            $ret_action = array(PARAM_ACTION_ID => $user_input->{PARAM_ACTION_ID}, PARAM_MANDATORY_PLAYBACK => 0);
            Control_Factory::add_close_dialog_and_apply_button($defs, $this, self::ACTION_CONFIRM_BACKUP_DLG, TR::t('yes'), $ret_action);
            Control_Factory::add_close_dialog_and_apply_button($defs, $this, self::ACTION_PLUGIN_ENTRY, TR::t('no'), $ret_action);

            return Action_Factory::show_dialog($defs, TR::t('yes_no_confirm_backup'));
        }

        return null;
    }

    /**
     * Search in VOD called by other plugins (Play in apps) through public_actions/vod_search.
     * Param: search - plain string or json encoded array with title and original_title (results of both are merged)
     * The media libraries to search in are selected in a dialog, the selection is remembered.
     * The TV playlist is not loaded and the active playlist is not changed.
     *
     * @param object $user_input
     * @return array
     */
    private function do_external_search($user_input)
    {
        hd_print_separator();
        hd_debug_print('EXTERNAL VOD SEARCH');
        hd_print_separator();

        $search_string = trim((string)safe_get_value($user_input, 'search', ''));
        $keywords = $search_string === '' ? array() : vod_standard::decode_search_keywords($search_string);
        if (empty($keywords)) {
            hd_debug_print('Nothing to search');
            return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_search_empty'));
        }

        hd_debug_print("search: $search_string");

        $this->plugin->init_plugin();
        if ($this->plugin->get_all_playlists_count() === 0) {
            hd_debug_print('No playlists');
            return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_no_playlists'));
        }

        $vod_ids = Starnet_Vod_Libraries_Screen::get_vod_playlists_ids($this->plugin);
        if (empty($vod_ids)) {
            hd_debug_print('No playlists with VOD');
            return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_no_vod_libraries'));
        }

        if (count($vod_ids) === 1) {
            return $this->run_external_search($search_string, $vod_ids);
        }

        return $this->show_external_search_dialog($search_string, $vod_ids);
    }

    /**
     * Dialog of the search in several media libraries: the remembered libraries, search, change the selection, cancel.
     * The list of the libraries (edit_list_config) has no OK, it is closed only by RETURN and always applied,
     * so the search is started and cancelled here.
     *
     * @param string $search_string
     * @param string[] $vod_ids
     * @return array
     */
    private function show_external_search_dialog($search_string, $vod_ids)
    {
        $names = array();
        foreach ($this->get_external_search_libraries($vod_ids) as $playlist_id) {
            $info = Starnet_Vod_Libraries_Screen::get_library_info($this->plugin, $playlist_id);
            $names[] = $info[PARAM_NAME];
        }

        $params = array('search' => $search_string);
        $keywords = vod_standard::decode_search_keywords($search_string);

        $defs = array();
        Control_Factory::add_label($defs, TR::t('search'), implode(' / ', $keywords));
        Control_Factory::add_multiline_label($defs, TR::t('vod_libraries_selected'), implode(', ', $names), 8);
        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, self::ACTION_EXTERNAL_SEARCH_APPLY, TR::t('search'), $params);
        if (defined('EditListConfigActionData::config_id')) {
            Control_Factory::add_close_dialog_and_apply_button($defs, $this, self::ACTION_EXTERNAL_SEARCH_SELECT,
                TR::t('vod_select_libraries'), $params);
        }
        Control_Factory::add_cancel_button($defs);

        return Action_Factory::show_dialog($defs, TR::t('vod_search_libraries'));
    }

    /**
     * List of the media libraries to search in, the remembered ones checked first in their order
     *
     * @param object $user_input
     * @return array|null
     */
    private function select_external_search_libraries($user_input)
    {
        hd_debug_print(null, true);

        $this->plugin->init_plugin();
        $vod_ids = Starnet_Vod_Libraries_Screen::get_vod_playlists_ids($this->plugin);
        $selected_ids = $this->get_external_search_libraries($vod_ids);
        $cfg = array();
        foreach ($selected_ids as $playlist_id) {
            $cfg[$playlist_id] = 1;
        }
        foreach ($vod_ids as $playlist_id) {
            if (!isset($cfg[$playlist_id])) {
                $cfg[$playlist_id] = 0;
            }
        }

        $all_items = array();
        $all_ids = array();
        foreach ($cfg as $playlist_id => $enabled) {
            $info = Starnet_Vod_Libraries_Screen::get_library_info($this->plugin, (string)$playlist_id);
            Action_Factory::add_gui_item($all_items, $all_ids, (string)$playlist_id, $info[PARAM_NAME], $info['icon']);
        }

        List_Utils::write_config_file(self::VOD_SEARCH_CONFIG_ID, $cfg);

        return Action_Factory::edit_list_config(self::VOD_SEARCH_CONFIG_ID, TR::t('vod_select_libraries'),
            $all_items, $selected_ids,
            null, null, null, null,
            User_Input_Handler_Registry::create_action($this, self::ACTION_EXTERNAL_SEARCH_SELECTED, null,
                array('search' => (string)safe_get_value($user_input, 'search', ''))));
    }

    /**
     * The list of the media libraries is closed: remember the selection and show the search dialog again
     *
     * @param object $user_input
     * @return array|null
     */
    private function apply_external_search_libraries($user_input)
    {
        hd_debug_print(null, true);

        $cfg = List_Utils::read_config_file(self::VOD_SEARCH_CONFIG_ID);
        safe_unlink(List_Utils::config_file_path(self::VOD_SEARCH_CONFIG_ID));

        $this->plugin->init_plugin();
        $vod_ids = Starnet_Vod_Libraries_Screen::get_vod_playlists_ids($this->plugin);
        $selected_ids = array();
        foreach ($cfg as $playlist_id => $enabled) {
            if ($enabled && in_array((string)$playlist_id, $vod_ids, true)) {
                $selected_ids[] = (string)$playlist_id;
            }
        }

        if (!empty($selected_ids)) {
            $this->plugin->set_parameter(PARAM_VOD_SEARCH_LIBRARIES, json_encode($selected_ids));
        }

        return $this->show_external_search_dialog((string)safe_get_value($user_input, 'search', ''), $vod_ids);
    }

    /**
     * Search in the remembered media libraries
     *
     * @param object $user_input
     * @return array|null
     */
    private function apply_external_search($user_input)
    {
        hd_debug_print(null, true);

        $this->plugin->init_plugin();
        $vod_ids = Starnet_Vod_Libraries_Screen::get_vod_playlists_ids($this->plugin);
        if (empty($vod_ids)) {
            return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_no_vod_libraries'));
        }

        return $this->run_external_search((string)safe_get_value($user_input, 'search', ''),
            $this->get_external_search_libraries($vod_ids));
    }

    /**
     * Remembered media libraries of the external search that still have VOD, all of them if nothing is remembered
     *
     * @param string[] $vod_ids
     * @return string[]
     */
    private function get_external_search_libraries($vod_ids)
    {
        $remembered = json_decode($this->plugin->get_parameter(PARAM_VOD_SEARCH_LIBRARIES, ''), true);
        $selected_ids = array();
        if (is_array($remembered)) {
            foreach ($remembered as $playlist_id) {
                if (in_array((string)$playlist_id, $vod_ids, true)) {
                    $selected_ids[] = (string)$playlist_id;
                }
            }
        }

        return empty($selected_ids) ? $vod_ids : $selected_ids;
    }

    /**
     * Continues a movie from the watch history of the box in the VOD of its playlist
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    private function play_recent($user_input, &$plugin_cookies)
    {
        $playlist_id = safe_get_value($user_input, PARAM_PLAYLIST_ID);
        $movie_id = safe_get_value($user_input, PARAM_MOVIE_ID);
        hd_debug_print("Play from the box history, playlist: $playlist_id, movie: $movie_id");

        // the plugin can be started by this action: the history item runs it without any screen of the plugin
        $this->plugin->init_plugin();

        if (empty($playlist_id) || empty($movie_id) || !$this->plugin->select_vod_playlist($playlist_id)) {
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
        }

        // as on entering the VOD: M3U VOD playlist is loaded to its database, providers init their data
        if (!$this->plugin->vod->fetchVodCategories()) {
            // the library needs the one-time code: it is asked and the movie is started then
            $auth_action = $this->plugin->vod->get_auth_action(User_Input_Handler_Registry::create_action($this,
                self::ACTION_PLAY_RECENT, null, array(PARAM_PLAYLIST_ID => $playlist_id, PARAM_MOVIE_ID => $movie_id)));
            if (!is_null($auth_action)) {
                return $auth_action;
            }

            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST));
        }

        $action = Starnet_Vod_Movie_List_Screen::play_movie($this->plugin, $movie_id, $user_input, $plugin_cookies);
        return $action === false ? Action_Factory::show_title_dialog(TR::t('err_channel_cant_start'), TR::t('warn_msg5')) : $action;
    }

    /**
     * The found movies open in the NewUI view (rows) when NewUI is on (r25+), otherwise in the classic one
     *
     * @param string $search_string
     * @param string[] $playlist_ids
     * @return array
     */
    private function run_external_search($search_string, $playlist_ids)
    {
        return Starnet_Vod_Libraries_Screen::make_search_action($this->plugin, $search_string, $playlist_ids,
            Starnet_Epfs_Handler::is_vod_strip_supported());
    }

    /**
     * @param string $title
     * @return array
     */
    private function show_old_player($title) {
        $qr_code = HD::get_qr_code(base64_decode(self::OLD_LINK), 'link_to_old.png');

        $defs = array();
        Control_Factory::add_label($defs, TR::t('required_firmware'), TR::t('err_required_firmware'));
        Control_Factory::add_label($defs, "Dune Product ID:",  get_product_id());
        Control_Factory::add_label($defs, "Dune Firmware:", get_raw_firmware_version());
        Control_Factory::add_label($defs, TR::t('download_link'), "");
        Control_Factory::add_vgap($defs, 20);
        if ($qr_code !== null) {
            HD::add_qr_code_defs($defs, $qr_code);
        }
        return Action_Factory::show_dialog($defs, $title);
    }

    /**
     * @return array
     */
    private function open_playlist_screen()
    {
        // the playlists dialog, ends with ACTION_RELOAD of this handler when the active playlist is changed
        return Starnet_Edit_Playlists_Screen::make_show_dialog_action(Starnet_Entry_Handler::ID, ACTION_RELOAD);
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    public function run_resume_state($user_input, &$plugin_cookies)
    {
        $action = $this->check_upgrade($user_input);
        if ($action !== null) {
            return $action;
        }

        hd_print_separator();
        hd_debug_print('LANUCH PLUGIN');

        $this->plugin->init_plugin(true);
        if ($this->plugin->get_all_playlists_count() === 0) {
            hd_debug_print('No playlists found. Open playlists page');
            return $this->open_playlist_screen();
        }

        $is_mandatory_playback = (int)safe_get_value($user_input, PARAM_MANDATORY_PLAYBACK);
        $auto_resume = $this->plugin->get_parameter(PARAM_AUTO_RESUME, SwitchOnOff::off);
        $auto_play = $this->plugin->get_parameter(PARAM_AUTO_PLAY, SwitchOnOff::off);
        hd_debug_print("Play button used: $is_mandatory_playback");
        hd_debug_print("Auto play:        $auto_play");
        hd_debug_print("Auto resume:      $auto_resume");

        $resume_owner = safe_get_value(get_resume_state_assoc(), 'plugin_name', '');
        hd_debug_print("Resume owner:     $resume_owner");

        $archive_tm = -1;
        $resume_is_favorite = 0;
        $mode = '';
        if ($user_input->action_id === self::ACTION_LAUNCH
            && ($is_mandatory_playback === 1 || SwitchOnOff::to_bool($auto_play))) {
            hd_debug_print('LANUCH PLUGIN AUTO PLAY MODE');
            $resume_state = get_resume_state_assoc();
            $mode = safe_get_value($resume_state, 'mode');
            $resume_group = safe_get_value($resume_state, 'plugin_tv_group', '');
            $resume_channel = safe_get_value($resume_state, 'plugin_tv_channel', '');
            $resume_is_favorite = safe_get_value($resume_state, 'plugin_tv_is_favorite', 0);
            $archive_tm = safe_get_value($resume_state, 'plugin_tv_archive_tm', -1);
            $simple_start = false;
        } else if ($user_input->action_id === self::ACTION_AUTO_RESUME) {
            if (!SwitchOnOff::to_bool($auto_resume)) {
                return null;
            }
            hd_debug_print('LANUCH PLUGIN AUTO RESUME MODE');
            $mode = safe_get_value($user_input, 'resume_mode');
            $resume_group = safe_get_value($user_input, 'resume_tv_group', '');
            $resume_channel = safe_get_value($user_input, 'resume_tv_channel', '');
            $resume_is_favorite = safe_get_value($user_input, 'resume_tv_is_favorite', 0);
            $archive_tm = safe_get_value($user_input, 'resume_tv_archive_tm', -1);
            $simple_start = false;
        } else {
            $simple_start = true;
        }

        if ($simple_start) {
            return $this->simple_start($plugin_cookies);
        }

        // $user_input:
        // handler_id => entry_handler
        // control_id => plugin_entry
        // action_id => auto_resume
        // mandatory_playback => 1
        // resume_mode => PLUGIN_TV_PLAYBACK
        // resume_media_url => {"channel_id":"213","group_id":"Общие"} // only in classic!
        // resume_media_url => {"screen_id":"vod_series","movie_id":"121681","episode_id":"121681"} // only for VOD
        // resume_tv_group => Общие
        // resume_tv_channel => 14035
        // resume_tv_is_favorite => 0
        // resume_tv_archive_tm => -1
        // resume_tv_trick_play => 0
        // resume_tv_trick_play_duration => -1
        // resume_vod_series_ndx => 0
        // play_mode => none
        // selected_media_url => tv_groups
        // orig_selected_media_url => tv_groups

        $is_playlist_changed = $this->plugin->get_parameter(PARAM_LAST_PLAYLIST) !== $this->plugin->get_active_playlist_id();
        hd_debug_print('current playlist changed: ' . var_export($is_playlist_changed, true));

        $is_owner = strpos($resume_owner, get_plugin_name()) !== false;
        if ($archive_tm !== -1 && (time() - $archive_tm) > 259200) {
            $archive_tm = -1;
        }

        $media_url = null;
        if (!empty($resume_group) && !empty($resume_channel)) {
            $media_url = MediaURL::decode();
            $media_url->{PARAM_GROUP_ID} = $resume_group;
            $media_url->{PARAM_CHANNEL_ID} = $resume_channel;
            $media_url->{PARAM_IS_FAVORITE} = $resume_is_favorite;
            $media_url->{PARAM_ARCHIVE_TM} = $archive_tm;
            hd_debug_print("MediaUrl" . $media_url, true);
        }

        if (!$this->plugin->load_channels($plugin_cookies)) {
            return $this->show_error($plugin_cookies);
        }

        if (!$is_playlist_changed && $is_owner && $mode === "PLUGIN_TV_PLAYBACK") {
            hd_debug_print('action: continue TV playback', true);
            return Action_Factory::tv_play($media_url);
        }

        if ($is_owner && $mode === "PLUGIN_VOD_PLAYBACK") {
            // the url of a VOD screen keeps the playlist of the movie, an url without it belongs to the active playlist
            $resume_url = MediaURL::decode(safe_get_value($user_input, 'resume_media_url'));
            $vod_playlist_id = safe_get_value($resume_url, PARAM_PLAYLIST_ID);
            hd_debug_print("VOD playlist: $vod_playlist_id");
            if ((!empty($vod_playlist_id) || !$is_playlist_changed) && $this->plugin->select_vod_playlist($vod_playlist_id)) {
                $vod_info = $this->plugin->vod->get_vod_info($resume_url);
                if ($vod_info !== null) {
                    hd_debug_print('action: continue VOD playback', true);
                    return Action_Factory::vod_play($vod_info);
                }
            }
        }

        if (!$is_playlist_changed && (SwitchOnOff::to_bool($auto_play) || $is_mandatory_playback === 1)) {
            hd_debug_print('action: TV playback', true);
            return Action_Factory::tv_play($media_url);
        }

        return $this->simple_start($plugin_cookies, false);
    }

    /**
     * @param object $plugin_cookies
     * @param bool $load_channels
     * @return array
     */
    public function simple_start(&$plugin_cookies, $load_channels = true)
    {
        $playlist_first = $this->plugin->get_parameter(PARAM_PLAYLIST_FIRST, SwitchOnOff::off);
        hd_debug_print('action: Simple start', true);
        if ($playlist_first === SwitchOnOff::on) {
            // the playlists dialog: the selected playlist is loaded and opens the TV groups
            return Starnet_Edit_Playlists_Screen::make_show_dialog_action(null, null, true);
        }

        if ($load_channels && !$this->plugin->load_channels($plugin_cookies)) {
            return $this->show_error($plugin_cookies);
        }

        return Action_Factory::open_folder(Starnet_Tv_Groups_Screen::ID, $this->plugin->get_plugin_title());
    }

    /**
     * @param object $plugin_cookies
     * @return array
     */
    public function show_error($plugin_cookies)
    {
        $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
        $actions[] = Action_Factory::open_folder(
            Starnet_Tv_Groups_Screen::ID,
            $this->plugin->get_plugin_title(),
            null,
            null,
            Action_Factory::show_title_dialog(TR::t('err_load_playlist'), Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST))
        );
        return Action_Factory::composite($actions);
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function handle_protect_action($user_input)
    {
        hd_debug_print(null, true);

        if (!isset($user_input->{PARAM_ACTION})) {
            return null;
        }

        $action = json_decode($user_input->{PARAM_ACTION});
        if (empty($action)) {
            $action = $user_input->{PARAM_ACTION};
        } else {
            $action = $action->params->{PARAM_ACTION};
        }

        $pass_settings = $this->plugin->get_parameter(PARAM_SETTINGS_PASSWORD);
        // strict string compare: '1e1' and '10' are not the same password
        if ((!empty($pass_settings) && (string)$pass_settings !== (string)safe_get_value($user_input, 'pass', ''))
            || is_null($action)) {
            return Action_Factory::show_error(false, TR::t('err_bad_pass'));
        }

        switch ($action) {
            case self::ACTION_CALL_PLAYLIST_SETTINGS:
                if (!$this->plugin->init_playlist_settings_db()) {
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_init_database'));
                }
                return Action_Factory::open_folder(
                    Starnet_Setup_Playlist_Screen::make_controls_media_url_str(static::ID), TR::t('setup_playlist'));

            case self::ACTION_CALL_PLUGIN_SETTINGS:
                return Action_Factory::open_folder(
                    Starnet_Setup_Plugin_Screen::make_controls_media_url_str(static::ID), TR::t('entry_setup'));

            case self::ACTION_CALL_PLAYLIST_SCREEN:
                return $this->open_playlist_screen();
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    // Settings backup and restore (top menu)

    /**
     * The firmware folder dialog for a backup: it always starts at the list of the drives
     *
     * @return array|null
     */
    private static function make_save_chooser()
    {
        $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
            array(
                PARAM_EXTENSION => 'zip',
                Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => self::ACTION_SAVE_FOLDER_SELECTED,
                Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
            )
        );
        return Starnet_Folder_Screen::make_chooser_action($media_url, TR::t('setup_backup_folder_path'));
    }

    /**
     * The firmware folder dialog can not start in a given folder, so the remembered folder is offered
     * by a dialog like the restore one: the folder itself, the last row opens the folder dialog
     *
     * @param string|null $folder
     * @return array|null null when no folder is remembered or it can not be written to
     */
    private function make_save_dialog($folder)
    {
        if (empty($folder)) {
            return null;
        }

        $folder = rtrim($folder, '/');
        // a smb folder of Android TV (smbclient): only whether it opens, a failed write is reported by the backup
        $available = smb_tree::is_remote_path($folder) ? smb_tree::smb_is_dir($folder) : (is_dir($folder) && is_writable($folder));
        if (!$available) {
            hd_debug_print("Backup folder is not available: $folder");
            return null;
        }

        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        // the path is shown as the user knows it: the network folder or the disk, not the mount point
        $this->add_restore_row($defs, self::ACTION_SAVE_LAST_FOLDER, 'recent_folder.png', smb_tree::get_readable_path($folder),
            User_Input_Handler_Registry::create_action($this, self::ACTION_SAVE_LAST_FOLDER, null,
                array(PARAM_FILEPATH => $folder)));
        $this->add_restore_row($defs, self::ACTION_SAVE_OTHER_FOLDER, 'folder.png', TR::load('setup_backup_other_folder'),
            User_Input_Handler_Registry::create_action($this, self::ACTION_SAVE_OTHER_FOLDER));

        // no dialog buttons: RETURN closes the list
        return Action_Factory::show_dialog($defs, TR::t('entry_backup_save'), 0, true,
            array('initial_sel_ndx' => 0, 'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT));
    }

    /**
     * @param string $folder
     * @return array
     */
    private function do_save_settings($folder)
    {
        if (Default_Dune_Plugin::do_backup_settings($folder) === false) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_backup'));
        }
        $this->plugin->set_parameter(PARAM_LAST_BACKUP_FOLDER, $folder);
        return Action_Factory::show_title_dialog(TR::t('information'), TR::t('setup_copy_done'));
    }

    /**
     * The same folder dialog as for a backup: the firmware chooser of a file is a full screen window,
     * the backups of the chosen folder are listed by make_restore_dialog()
     *
     * @return array|null
     */
    private static function make_restore_chooser()
    {
        $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
            array(
                PARAM_EXTENSION => 'zip',
                Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => self::ACTION_RESTORE_FOLDER_SELECTED,
                Starnet_Folder_Screen::PARAM_CHOOSE_FILE => self::ACTION_RESTORE_FILE_SELECTED,
                Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
                Starnet_Folder_Screen::PARAM_READ_ONLY => true,
            )
        );
        return Starnet_Folder_Screen::make_chooser_action($media_url, TR::t('setup_backup_folder_path'));
    }

    /**
     * Dialog with the newest backups of the folder listed like the TV search result, a row restores the backup.
     * Only the folder itself is searched, not its subfolders. The last row opens the folder dialog
     *
     * @param string $folder
     * @return array|null null when the folder is not there (a network share that is not mounted) or has no backups
     */
    private function make_restore_dialog($folder)
    {
        hd_debug_print("Backups folder: $folder");

        $folder = rtrim($folder, '/');
        if (smb_tree::is_remote_path($folder)) {
            // a smb folder of Android TV: listed by smbclient
            $files = smb_tree::smb_list_files($folder, self::BACKUP_FILE_PATTERN);
            if ($files === false) {
                return null;
            }
        } else if (is_dir($folder)) {
            $files = glob_dir($folder, self::BACKUP_FILE_PATTERN);
        } else {
            return null;
        }

        $backups = array();
        foreach ($files as $file) {
            preg_match(self::BACKUP_FILE_PATTERN, basename($file), $m);
            // the date and the time in the name sort as a string, the version decides within the same minute
            $backups["$m[2] $m[3]:$m[4] $m[1]"] = $file;
        }

        if (empty($backups)) {
            return null;
        }

        krsort($backups);
        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        $idx = 0;
        foreach (array_slice($backups, 0, self::MAX_RESTORE_ITEMS, true) as $key => $path) {
            list($date, $time, $version) = explode(' ', $key);
            $text = "$date  $time  ($version)";
            $this->add_restore_row($defs, self::ACTION_RESTORE_FILE . '_' . $idx++, 'zip_file.png', $text,
                User_Input_Handler_Registry::create_action($this, self::ACTION_RESTORE_FILE, null,
                    array(PARAM_FILEPATH => $path, self::PARAM_BACKUP_FOLDER => $folder)));
        }

        $this->add_restore_row($defs, self::ACTION_RESTORE_OTHER_FOLDER, 'folder.png', TR::load('setup_backup_other_folder'),
            User_Input_Handler_Registry::create_action($this, self::ACTION_RESTORE_OTHER_FOLDER));

        // no dialog buttons: RETURN closes the list
        return Action_Factory::show_dialog($defs, TR::t('setup_restore_settings'), 0, true,
            array('initial_sel_ndx' => 0, 'max_height' => Starnet_Vod_Search_Screen::DLG_MAX_HEIGHT));
    }

    /**
     * A list button as in the TV search result: the icon and the text on the left, no frame of a dialog button
     *
     * @param array &$defs
     * @param string $name
     * @param string $icon image of the plugin
     * @param string $text plain text
     * @param array $action run after the dialog is closed
     * @return void
     */
    private function add_restore_row(&$defs, $name, $icon, $text, $action)
    {
        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => null,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::params => array(
                'button_caption_centered' => 'no',
                'button_style' => 'smart_label',
                'button_height' => Starnet_Vod_Search_Screen::DLG_BUTTON_HEIGHT,
            ),
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => '<gap width="10"/><icon width="40" height="40" dy="4">'
                    . htmlspecialchars(get_image_path($icon), ENT_QUOTES, 'UTF-8') . '</icon><gap width="15"/><text dy="0">'
                    . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</text>',
                GuiButtonDef::width => Starnet_Vod_Search_Screen::DLG_BUTTON_WIDTH,
                GuiButtonDef::push_action => Action_Factory::close_dialog_and_run($action),
            ),
        );
    }

    /**
     * @param string $name
     * @param string $filename
     * @param string $folder the folder the backup was chosen in, remembered again after the restore replaced the settings
     * @return array
     */
    private function do_restore_settings($name, $filename, $folder = '')
    {
        // Nothing is destroyed until the archive is unpacked and verified below - a corrupt
        // or unreadable backup must leave the current settings untouched.
        $temp_folder = get_temp_path('restore');
        delete_directory($temp_folder);
        $tmp_filename = get_temp_path($name);
        try {
            hd_debug_print("Copy $filename to $tmp_filename");
            $copied = smb_tree::is_remote_path($filename)
                ? smb_tree::smb_download($filename, $tmp_filename)
                : copy($filename, $tmp_filename);
            if (!$copied) {
                throw new Exception(TR::t('err_copy__2', $filename, $tmp_filename));
            }

            $unzip = new ZipArchive();
            $out = $unzip->open($tmp_filename);
            if ($out !== true) {
                throw new Exception(TR::t('err_unzip__2', $tmp_filename, $out));
            }

            // Check if zip is empty
            $first_file = $unzip->getNameIndex(0);
            if (empty($first_file)) {
                $unzip->close();
                throw new Exception(TR::t('err_empty_zip__1', $tmp_filename));
            }

            if (!$unzip->extractTo($temp_folder)) {
                $unzip->close();
                throw new Exception(TR::t('err_unzip__2', basename($tmp_filename), $unzip->getStatusString()));
            }

            for ($i = 0; $i < $unzip->numFiles; ++$i) {
                $stat_index = $unzip->statIndex($i);
                touch("$temp_folder/{$stat_index['name']}", $stat_index['mtime']);
            }
            $unzip->close();
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
            safe_unlink($tmp_filename);
            return Action_Factory::show_title_dialog(TR::t('err_restore'), $ex->getMessage());
        }

        safe_unlink($tmp_filename);

        // the archive is good - only now drop the current state
        Epg_Manager_Json::clear_epg_files();
        Epg_Manager_Xmltv::clear_epg_files();
        $this->plugin->reset_playlist_db();
        $this->plugin->reset_playlist_settings_db();
        $this->plugin->clear_playlist_cache(null);

        // keep the current databases and image cache aside so a failed restore can be rolled back
        $rollback = array();
        $ext = ".db";
        foreach (glob_dir(get_data_path(), "/$ext$/i") as $file) {
            hd_debug_print("Rename $file to $file.prev");
            if (rename($file, "$file.prev")) {
                $rollback["$file.prev"] = $file;
            } else {
                hd_debug_print("Failed to preserve $file");
            }
        }

        $cached_img = get_data_path(CACHED_IMAGE_SUBDIR);
        $cached_img_prev = get_data_path(CACHED_IMAGE_SUBDIR . '_prev');
        $cached_img_saved = is_dir($cached_img) && rename($cached_img, $cached_img_prev);

        /** @var SplFileInfo[] $files */
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($temp_folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST);

        $failed = array();
        foreach ($files as $src) {
            /** @noinspection PhpUndefinedMethodInspection */
            $name = $files->getSubPathName();
            $dest = get_data_path($name);
            if ($src->isDir()) {
                create_path($dest);
            } else {
                if (preg_match('/lcfg_proiptv_epg_.+\.txt/i', $name)) {
                    $dest = "/config/$name";
                }
                $mtime = filemtime($src);
                // the temp dir and the data dir are usually on different mounts, so this is a
                // copy and not a rename - and touch() would happily create an empty file if the
                // move had failed, so it only runs once the file is actually there
                if (move_file((string)$src, $dest)) {
                    touch($dest, $mtime);
                } else {
                    $failed[] = $name;
                }
            }
        }

        clearstatcache();

        if (!empty($failed)) {
            hd_debug_print('Restore failed for: ' . implode(', ', $failed));
            // put the preserved copies back - a restored file that did make it is
            // overwritten by its original
            foreach ($rollback as $prev => $file) {
                safe_unlink($file);
                rename($prev, $file);
            }
            if ($cached_img_saved) {
                delete_directory($cached_img);
                rename($cached_img_prev, $cached_img);
            }

            $this->plugin->init_plugin(true);
            return Action_Factory::show_title_dialog(TR::t('err_restore'),
                TR::t('err_copy__2', implode(', ', $failed), get_data_path()));
        }

        foreach (array_keys($rollback) as $prev) {
            safe_unlink($prev);
        }
        if ($cached_img_saved) {
            delete_directory($cached_img_prev);
        }

        // force plugin to fully reinit
        $this->plugin->init_plugin(true);

        // the restored common.db has the folder of the time of the backup, if any
        if (!empty($folder)) {
            $this->plugin->set_parameter(PARAM_LAST_BACKUP_FOLDER, $folder);
        }

        $actions[] = Action_Factory::show_title_dialog(TR::t('information'), TR::t('setup_restore_done'));
        $actions[] = User_Input_Handler_Registry::create_action($this, ACTION_RELOAD);
        return Action_Factory::composite($actions);
    }
}
