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

require_once 'lib/abstract_sources_dialog.php';

/**
 * Dialog of the XMLTV sources of the active playlist (see Abstract_Sources_Dialog): the sources of the playlist and
 * the external ones. PLAY indexes the focused source, STOP stops it, INFO shows its info, CLEAR clears its cache.
 * While a source is downloaded or indexed the dialog is refreshed by the timer.
 */
class Starnet_Xmltv_Sources_Dialog extends Abstract_Sources_Dialog
{
    const ID = 'xmltv_sources_dialog';

    const ACTION_REMOVE_ITEM_DLG_APPLY = 'remove_item_apply';
    const ACTION_IMPORT_LIST = 'import_list';

    const CONTROL_CACHE_TIME = 'cache_time';

    /**
     * @var Hashed_Array|null all sources, read once by get_all_ids() for a refresh of the dialog
     */
    protected $sources;

    /**
     * @var int frame of the animated icon of a source in progress
     */
    protected $ticker = 1;

    ///////////////////////////////////////////////////////////////////////
    // Abstract_Sources_Dialog

    /**
     * @inheritDoc
     */
    protected function get_title()
    {
        return TR::t('setup_edit_xmltv_list');
    }

    /**
     * @inheritDoc
     */
    protected function get_all_ids()
    {
        $this->sources = $this->plugin->get_xmltv_sources(XMLTV_SOURCE_ALL);
        return $this->sources->get_keys();
    }

    /**
     * @inheritDoc
     */
    protected function get_selected_ids()
    {
        return $this->plugin->get_selected_xmltv_ids();
    }

    /**
     * @inheritDoc
     */
    protected function set_selected_ids($ids)
    {
        $this->plugin->set_selected_xmltv_ids($ids);
        Epg_Manager_Xmltv::update_active_sources($this->plugin->get_active_sources());
    }

    /**
     * @inheritDoc
     */
    protected function get_row_caption($id, $plugin_cookies)
    {
        if ($this->sources === null) {
            $this->get_all_ids();
        }

        $item = $this->sources->get($id);
        $uri = safe_get_value($item, PARAM_URI, '');
        $name = safe_get_value($item, PARAM_NAME, '');
        if (empty($name)) {
            $name = empty($uri) ? 'Unrecognized or bad xmltv entry' : $uri;
        }

        $cached_xmltv_file = $this->get_cache_file($id);
        if (Epg_Manager_Xmltv::is_index_locked($id, INDEXING_ALL)) {
            $status = self::get_locked_status($id, $uri, $cached_xmltv_file);
            $icon = get_image_path("refresh$this->ticker.png");
        } else {
            $status = file_exists($cached_xmltv_file) ? format_datetime('Y-m-d H:i', filemtime($cached_xmltv_file)) : '';
            $pl_source = $this->plugin->get_xmltv_source_parameters($id, true);
            if (empty($pl_source)) {
                $icon = get_image_path('link.png');
            } else {
                $ext_source = $this->plugin->get_xmltv_source_parameters($id, false);
                $icon = get_image_path(empty($ext_source) ? 'm3u_file.png' : 'both_file.png');
            }
        }

        return array(self::make_row_text($name, $status), $icon);
    }

    /**
     * @inheritDoc
     */
    protected function get_add_caption()
    {
        return TR::t('edit_list_add_source');
    }

    /**
     * @inheritDoc
     */
    protected function do_add()
    {
        $menu_items = array();
        $this->add_new_source_items($menu_items);
        return Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * @inheritDoc
     */
    protected function toggle_source($id, $plugin_cookies)
    {
        $this->changed = true;
        if ($this->plugin->is_selected_xmltv_id($id)) {
            $this->plugin->remove_selected_xmltv_id($id);
            Epg_Manager_Xmltv::update_active_sources($this->plugin->get_active_sources());
            return null;
        }

        $this->plugin->add_selected_xmltv_id($id);
        Epg_Manager_Xmltv::update_active_sources($this->plugin->get_active_sources());
        if (file_exists($this->get_cache_file($id))) {
            return null;
        }

        return $this->start_indexing($id, $plugin_cookies);
    }

    /**
     * @inheritDoc
     */
    protected function add_menu_items(&$menu_items, $id)
    {
        if ($id !== null) {
            $params = array(self::PARAM_SOURCE_ID => $id);
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, GUI_EVENT_KEY_INFO,
                TR::t('xmltv_info_dlg'), 'info.png', $params);
            $menu_items[] = Control_Factory::menu_separator();
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_INDEX_EPG,
                TR::t('entry_index_epg'), SKIN_SETUP_ICON, $params);
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CLEAR_CACHE,
                TR::t('entry_epg_cache_clear_menu'), 'brush.png', $params);
        }
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CALL_CLEAR_ALL_EPG,
            TR::t('entry_epg_cache_clear_all'), 'brush.png');

        if ($this->plugin->is_channels_loaded()) {
            $check_items = array();
            if ($id !== null && $this->is_source_ready($id)) {
                $check_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CHECK_EPG,
                    TR::t('entry_epg_check_ids'), 'search.png', array(self::PARAM_SOURCE_ID => $id));
            }

            foreach ($this->plugin->get_selected_xmltv_ids() as $selected_source) {
                if ($this->is_source_ready($selected_source)) {
                    $check_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CHECK_SELECTED_EPG,
                        TR::t('entry_epg_selected_check_ids'), 'search.png');
                    break;
                }
            }

            if (!empty($check_items)) {
                $menu_items[] = Control_Factory::menu_separator();
                $menu_items = array_merge($menu_items, $check_items);
            }
        }

        $menu_items[] = Control_Factory::menu_separator();
        $this->add_new_source_items($menu_items);
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            $this->plugin->show_export_dialog($this, 'xmltv_sources_list.txt'), TR::t('export_list'));

        if ($id !== null) {
            $item = $this->plugin->get_xmltv_source_parameters($id, true);
            if (!empty($item)) {
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_TO_EXTERNAL_SOURCE,
                    TR::t('edit_list_add_to_external_source'), 'copy.png', array(self::PARAM_SOURCE_ID => $id));
            }
        }

        $menu_items[] = Control_Factory::menu_separator();
        if ($id !== null) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_DELETE,
                TR::t('delete'), 'remove.png', array(self::PARAM_SOURCE_ID => $id));
        }
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'), $this, ACTION_CONFIRM_CLEAR_DLG_APPLY),
            TR::t('delete_all'), 'remove.png');
    }

    /**
     * @inheritDoc
     */
    protected function do_edit($id)
    {
        $source = XMLTV_SOURCE_PLAYLIST;
        $item = $this->plugin->get_xmltv_source_parameters($id, true);
        if (empty($item)) {
            $source = XMLTV_SOURCE_EXTERNAL;
            $item = $this->plugin->get_xmltv_source_parameters($id, false);
        }

        if (empty($item)) {
            return null;
        }

        hd_debug_print("source: $source, item: " . json_format_unescaped($item), true);
        return $this->do_edit_url_dlg($source, $id);
    }

    /**
     * @inheritDoc
     */
    protected function get_extra_key_actions()
    {
        return array(
            GUI_EVENT_KEY_INFO => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_INFO),
            GUI_EVENT_KEY_PLAY => User_Input_Handler_Registry::create_action($this, ACTION_INDEX_EPG),
            GUI_EVENT_KEY_STOP => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_STOP),
            GUI_EVENT_KEY_CLEAR => User_Input_Handler_Registry::create_action($this, ACTION_CLEAR_CACHE),
        );
    }

    /**
     * is_indexing_poll_needed() keeps the timer a few ticks after the last lock: the indexing script writes its done
     * marker after the locks are removed
     *
     * @inheritDoc
     */
    protected function is_timer_needed($plugin_cookies)
    {
        return $this->plugin->is_indexing_poll_needed();
    }

    /**
     * @inheritDoc
     */
    protected function on_timer($user_input, $plugin_cookies)
    {
        if (++$this->ticker > 3) {
            $this->ticker = 1;
        }

        $actions[] = $this->reset_dialog_keep_focus($user_input, $plugin_cookies);

        // the end of background indexing, see Epg_Manager_Xmltv::notify_indexing_done()
        $done_action = $this->plugin->get_indexing_done_actions($plugin_cookies);
        if ($done_action !== null) {
            $actions[] = $done_action;
        }

        return Action_Factory::composite($actions);
    }

    ///////////////////////////////////////////////////////////////////////
    // User_Input_Handler interface

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $this->ensure_plugin_loaded($plugin_cookies);
        $control_id = $user_input->control_id;
        switch ($control_id) {
            case GUI_EVENT_KEY_INFO:
                $id = $this->get_source_id($user_input);
                return $id === null ? null : $this->do_show_xmltv_info($id);

            case ACTION_INDEX_EPG:
                // an action posted after a change of a source brings its id: the focus may stand on another one
                $id = isset($user_input->{PARAM_HASH}) ? (string)$user_input->{PARAM_HASH} : $this->get_source_id($user_input);
                return $id === null ? null : $this->start_indexing($id, $plugin_cookies);

            case GUI_EVENT_KEY_STOP:
                $id = $this->get_source_id($user_input);
                if ($id !== null && Epg_Manager_Xmltv::is_index_locked($id, INDEXING_ALL)) {
                    Epg_Manager_Xmltv::clear_epg_files($id);
                }
                return $this->reset_dialog($id, $plugin_cookies);

            case ACTION_CLEAR_CACHE:
            case ACTION_CALL_CLEAR_ALL_EPG:
                $id = $this->get_source_id($user_input);
                if ($control_id === ACTION_CLEAR_CACHE) {
                    if ($id === null) {
                        return null;
                    }
                    Epg_Manager_Xmltv::clear_epg_files($id);
                    $affected = in_array_id($id, $this->plugin->get_selected_xmltv_ids());
                } else {
                    Epg_Manager_Xmltv::clear_epg_files(null);
                    $affected = true;
                }

                if ($affected) {
                    $this->changed = true;
                    $this->plugin->reset_channels_loaded();
                }
                return $this->reset_dialog($id, $plugin_cookies);

            case ACTION_ITEM_DELETE:
                $id = $this->get_source_id($user_input);
                if ($id === null) {
                    return null;
                }
                return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_msg'), $this,
                    self::ACTION_REMOVE_ITEM_DLG_APPLY, null, 0, array(self::PARAM_SOURCE_ID => $id));

            case self::ACTION_REMOVE_ITEM_DLG_APPLY:
                $id = $this->get_source_id($user_input);
                if ($id === null) {
                    return null;
                }

                $params = $this->plugin->get_xmltv_source_parameters($id, false);
                if (empty($params)) {
                    // a source of the playlist is not deleted
                    return Action_Factory::show_error(false, TR::t('edit_list_title_cant_delete'));
                }

                // the focus moves to the next source, to the previous one when the last one is deleted
                $rows = $this->get_rows();
                $idx = array_search($id, $rows, true);
                Epg_Manager_Xmltv::clear_epg_files($id);
                $this->plugin->remove_xmltv_source($id, false);
                $this->plugin->cleanup_active_xmltv_source();
                $this->changed = true;

                $rows = $this->get_rows();
                $focus = empty($rows) ? null : $rows[min((int)$idx, count($rows) - 1)];
                return $this->reset_dialog($focus, $plugin_cookies);

            case ACTION_CONFIRM_CLEAR_DLG_APPLY:
                if ($this->plugin->get_xmltv_epg_manager() === null) {
                    return null;
                }

                foreach ($this->plugin->get_xmltv_sources_hashes(XMLTV_SOURCE_EXTERNAL) as $hash) {
                    Epg_Manager_Xmltv::clear_epg_files($hash);
                    $this->plugin->remove_xmltv_source($hash, false);
                }
                $this->plugin->cleanup_active_xmltv_source();
                $this->changed = true;
                return $this->reset_dialog(null, $plugin_cookies);

            case ACTION_ADD_TO_EXTERNAL_SOURCE:
                $id = $this->get_source_id($user_input);
                $item = $id === null ? null : $this->plugin->get_xmltv_source_parameters($id, true);
                if (!empty($item)) {
                    $this->plugin->set_xmltv_source_parameters($item, false);
                }
                return $this->reset_dialog($id, $plugin_cookies);

            case ACTION_URL_DLG_APPLY:
                return $this->apply_edit_url_dlg($user_input, $plugin_cookies);

            case ACTION_ADD_PRESET:
                $menu_items = array();
                foreach ($this->plugin->get_epg_xmltv_presets() as $key => $preset) {
                    $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_SELECTED_PRESET,
                        $key, null, $preset);
                }
                return Action_Factory::show_popup_menu($menu_items);

            case ACTION_ADD_SELECTED_PRESET:
                return $this->apply_add_preset($user_input, $plugin_cookies);

            case self::ACTION_IMPORT_LIST:
                // the file chooser is shown instead of the dialog, the dialog is shown again after it
                $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
                    array(
                        PARAM_EXTENSION => TEXT_FILE_PATTERN,
                        Starnet_Folder_Screen::PARAM_CHOOSE_FILE => ACTION_FILE_SELECTED,
                        Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
                        Starnet_Folder_Screen::PARAM_READ_ONLY => true,
                        PARAM_END_ACTION => self::ACTION_REOPEN,
                    )
                );
                return Action_Factory::close_dialog_and_run(
                    Starnet_Folder_Screen::make_popup_chooser_action($media_url, TR::t('select_file')));

            case ACTION_FILE_SELECTED:
                return $this->selected_text_file($user_input, $plugin_cookies);

            case ACTION_EXPORT_APPLY_DLG:
                // the input dialog of the name is closed, the list dialog is closed for the folder chooser
                $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
                    array(
                        Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => ACTION_EXPORT_FOLDER_SELECTED,
                        Starnet_Folder_Screen::PARAM_ADD_PARAMS => $user_input->{CONTROL_EDIT_NAME},
                        Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
                        PARAM_END_ACTION => self::ACTION_REOPEN,
                    )
                );
                // opened after the dialog is closed: the firmware chooser started with it shows no network folders
                return Action_Factory::close_dialog_and_run(
                    Starnet_Folder_Screen::make_popup_chooser_action($media_url, TR::t('select_folder')));

            case ACTION_EXPORT_FOLDER_SELECTED:
                $error = $this->do_export_xmltv_sources($user_input);
                return $error !== null ? $error : $this->make_dialog(null, $plugin_cookies);

            case ACTION_CHECK_EPG:
                $id = $this->get_source_id($user_input);
                return $id === null ? null : $this->do_check_epg_ids($id);

            case ACTION_CHECK_SELECTED_EPG:
                return $this->do_check_epg_ids(null);
        }

        return parent::handle_user_input($user_input, $plugin_cookies);
    }

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// Protected methods

    /**
     * @param string $id
     * @return string
     */
    protected function get_cache_file($id)
    {
        return $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$id.xmltv";
    }

    /**
     * The source is downloaded and indexed
     *
     * @param string $id
     * @return bool
     */
    protected function is_source_ready($id)
    {
        return !Epg_Manager_Xmltv::is_index_locked($id, INDEXING_ALL) && file_exists($this->get_cache_file($id));
    }

    /**
     * Downloads and indexes the source again, the dialog is refreshed by the timer while it runs
     *
     * @param string $id
     * @param object $plugin_cookies
     * @return array
     */
    protected function start_indexing($id, $plugin_cookies)
    {
        Epg_Manager_Xmltv::clear_epg_files($id);
        if (in_array_id($id, $this->plugin->get_selected_xmltv_ids())) {
            $this->changed = true;
        }

        $this->plugin->run_bg_epg_indexing($id, INDEXING_ALL, true);
        return $this->reset_dialog($id, $plugin_cookies);
    }

    /**
     * Items to add a source: a preset, an url, a list from a file
     *
     * @param array $menu_items
     * @return void
     */
    protected function add_new_source_items(&$menu_items)
    {
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_PRESET,
            TR::t('edit_list_add_preset'), 'epg.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            $this->do_edit_url_dlg(XMLTV_SOURCE_EXTERNAL), TR::t('edit_list_add_url'), 'link.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, self::ACTION_IMPORT_LIST,
            TR::t('edit_list_import_list'), 'text_file.png');
    }

    /**
     * Stage of a locked source: downloading -> unpacking -> indexing.
     * Curl_Wrapper downloads into tempnam(cache dir, crc32(url) . '_curl_') and moves it to <hash>.xmltv.tmp when done,
     * then unpack_xmltv() extracts <hash>.xmltv.tmp (renamed to <hash>.xmltv.gz for gzip) into <hash>.xmltv.
     *
     * @param string $key
     * @param string $url
     * @param string $cached_xmltv_file
     * @return string
     */
    protected static function get_locked_status($key, $url, $cached_xmltv_file)
    {
        // the strings are made for the two columns of the old list: 'title|status'
        if (!Epg_Manager_Xmltv::is_index_locked($key, INDEXING_DOWNLOAD)) {
            return ltrim(TR::load('edit_list_title_info_index__1', ''), '|');
        }

        if (file_exists("$cached_xmltv_file.tmp") || file_exists("$cached_xmltv_file.gz")) {
            return ltrim(TR::load('edit_list_title_info_unpack__1', ''), '|');
        }

        // sizes change between timer refreshes
        clearstatcache();
        $downloaded = 0;
        $tmp_files = glob(dirname($cached_xmltv_file) . '/' . hash('crc32', $url) . '_curl_*');
        if (!empty($tmp_files)) {
            foreach ($tmp_files as $tmp_file) {
                $downloaded += (float)sprintf('%u', filesize($tmp_file));
            }
        }

        return ltrim(TR::load('edit_list_title_info_download__2', '', format_size($downloaded)), '|');
    }

    /**
     * @param string $source
     * @param string $id
     * @return array|null
     */
    protected function do_edit_url_dlg($source, $id = '')
    {
        hd_debug_print(null, true);
        hd_debug_print("ID: $id, Source: $source", true);
        $defs = array();

        Control_Factory::add_vgap($defs, 20);

        $param[CONTROL_ACTION_SOURCE] = $source;
        if (empty($id)) {
            $window_title = TR::t('edit_list_add_url');
            $item = array();
            $cache_selected = XMLTV_CACHE_AUTO;
            $url = 'http://';
        } else {
            $param[CONTROL_ACTION_EDIT] = $id;
            $window_title = TR::t('edit_list_edit_item');
            $item = $this->plugin->get_xmltv_source_parameters($id, (bool)($source & XMLTV_SOURCE_PLAYLIST));
            $cache_selected = safe_get_value($item, PARAM_CACHE, XMLTV_CACHE_AUTO);
            $url = safe_get_value($item, PARAM_URI, '');
        }

        if ($source & XMLTV_SOURCE_EXTERNAL) {
            $name = safe_get_value($item, PARAM_NAME);

            Control_Factory::add_label($defs, '', TR::t('name'), -10);
            Control_Factory::add_text_field($defs, $this, CONTROL_EDIT_NAME, '', $name,
                false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

            Control_Factory::add_label($defs, '', TR::t('url'), -10);
            Control_Factory::add_text_field($defs, $this, CONTROL_URL_PATH, '', $url,
                false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);
        }

        foreach (array(XMLTV_CACHE_AUTO, 0.25, 0.5, 1, 2, 3, 4, 5, 6, 7) as $value) {
            $opts[$value] = $value !== XMLTV_CACHE_AUTO ? $value : TR::t('auto');
        }
        Control_Factory::add_label($defs, '', TR::t('entry_epg_cache_time'), -10);
        Control_Factory::add_combobox($defs, $this, self::CONTROL_CACHE_TIME, '', $cache_selected,
            $opts, Control_Factory::DLG_CONTROLS_WIDTH);

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_URL_DLG_APPLY, TR::t('ok'), $param);
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, $window_title);
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function apply_edit_url_dlg($user_input, $plugin_cookies)
    {
        hd_debug_print(null, true);

        $source = $user_input->{CONTROL_ACTION_SOURCE};
        $is_playlist = (bool)($source & XMLTV_SOURCE_PLAYLIST);
        if (isset($user_input->{CONTROL_ACTION_EDIT})) {
            // edit existing url
            $id = $user_input->{CONTROL_ACTION_EDIT};
            $item = $this->plugin->get_xmltv_source_parameters($id, $is_playlist);
        } else {
            $id = '';
            $item[PARAM_TYPE] = PARAM_LINK;
        }

        if (isset($user_input->{CONTROL_URL_PATH})) {
            $item[PARAM_URI] = $user_input->{CONTROL_URL_PATH};
            if (($source & XMLTV_SOURCE_EXTERNAL) && !is_proto_http($item[PARAM_URI])) {
                return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_incorrect_url'));
            }
            $new_id = Hashed_Array::hash($item[PARAM_URI]);
        } else {
            $new_id = $id;
        }

        if (isset($user_input->{CONTROL_EDIT_NAME})) {
            $item[PARAM_NAME] = $user_input->{CONTROL_EDIT_NAME};
            if (empty($item[PARAM_NAME])) {
                $item[PARAM_NAME] = $item[PARAM_URI];
            }
        }

        $item[PARAM_HASH] = $new_id;
        $item[PARAM_CACHE] = $user_input->{self::CONTROL_CACHE_TIME};

        hd_debug_print("Save source ID: $new_id, old ID: $id, params: " . json_format_unescaped($item), true);

        // the cache belongs to the url (its hash): only a new source or a new url is downloaded again.
        // A new name keeps it, a new cache time is applied by the next check of the source
        $new_source = empty($id) || $id !== $new_id;
        if (empty($id)) {
            Epg_Manager_Xmltv::clear_epg_files($new_id);
            $this->plugin->set_xmltv_source_parameters($item, false);
        } else {
            if ($new_source) {
                Epg_Manager_Xmltv::clear_epg_files($id);
            }
            // the source stays in the table it was edited in
            if ($id !== $new_id && ($source & XMLTV_SOURCE_EXTERNAL)) {
                $this->plugin->remove_xmltv_source($id, $is_playlist);
                $this->plugin->set_xmltv_source_parameters($item, $is_playlist);
            } else {
                $this->plugin->update_xmltv_source_parameters($item, $is_playlist);
            }
            // the selection belongs to the id: a new url keeps the source selected in its place (its priority)
            if ($id !== $new_id && $this->plugin->is_selected_xmltv_id($id)) {
                $selected = array();
                foreach ($this->plugin->get_selected_xmltv_ids() as $hash) {
                    $selected[] = (string)$hash === (string)$id ? (string)$new_id : $hash;
                }
                $this->plugin->set_selected_xmltv_ids(array_values(array_unique($selected)));
            }
            $this->changed = true;
        }

        if ($new_source) {
            return $this->start_indexing((string)$new_id, $plugin_cookies);
        }

        return $this->reset_dialog((string)$new_id, $plugin_cookies);
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function apply_add_preset($user_input, $plugin_cookies)
    {
        hd_debug_print(null, true);

        $id = Hashed_Array::hash($user_input->{CONTROL_URL_PATH});
        if ($this->plugin->get_xmltv_sources(XMLTV_SOURCE_ALL)->get_idx($id) !== false) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_already_exist'));
        }
        $item[PARAM_TYPE] = PARAM_LINK;
        $item[PARAM_NAME] = $user_input->{COLUMN_NAME};
        $item[PARAM_URI] = $user_input->{CONTROL_URL_PATH};
        $item[PARAM_HASH] = $id;
        $item[PARAM_CACHE] = $user_input->{self::CONTROL_CACHE_TIME};

        $this->plugin->set_xmltv_source_parameters($item, false);
        return $this->reset_dialog((string)$id, $plugin_cookies);
    }

    /**
     * A list of the sources is imported from a text file, the dialog is shown again after the result
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    protected function selected_text_file($user_input, $plugin_cookies)
    {
        $reopen = $this->make_dialog(null, $plugin_cookies);
        $selected_media_url = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});

        hd_debug_print('Choosed file: ' . $selected_media_url->{PARAM_FILEPATH}, true);
        // a smb file of Android TV is read from a local copy
        $lines = smb_tree::read_file_lines($selected_media_url->{PARAM_FILEPATH});
        if ($lines === false || (count($lines) === 1 && trim($lines[0]) === '')) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_empty_file'), $reopen);
        }

        $old_count = $this->plugin->get_xmltv_sources_count(XMLTV_SOURCE_EXTERNAL);

        $new_count = $old_count;
        $lines[0] = trim($lines[0], "\x0B\xEF\xBB\xBF");
        foreach ($lines as $line) {
            $line = trim($line);
            hd_debug_print("Load string: '$line'", true);
            $name = $link = $hash = '';
            /** @var array $m */
            if (preg_match(NAMED_LINK_PATTERN, $line, $m)) {
                // the export writes 'name@link': checked first, a name that is an url is not a bare link
                $hash = Hashed_Array::hash($m[2]);
                $name = $m[1];
                $link = $m[2];
            } else if (preg_match(HTTP_PATTERN, $line, $m)) {
                $hash = Hashed_Array::hash($line);
                $name = $m[2];
                $link = $line;
            } else if (preg_match(PROVIDER_PATTERN, $line, $m)) {
                $hash = Hashed_Array::hash($m[2]);
                $name = $m[1];
                $link = $m[2];
            }

            if (empty($name) || empty($link) || empty($hash)) {
                hd_debug_print("line skipped: '$line'");
                continue;
            }

            $params = $this->plugin->get_xmltv_source_parameters($hash, false);
            if (!empty($params)) {
                hd_debug_print("already exist: $hash", true);
                continue;
            }

            ++$new_count;
            $item = array(
                PARAM_HASH => $hash,
                PARAM_TYPE => PARAM_LINK,
                PARAM_NAME => $name,
                PARAM_URI => $link,
                PARAM_CACHE => XMLTV_CACHE_AUTO
            );

            $this->plugin->set_xmltv_source_parameters($item, false);
            hd_debug_print("import link: '$link' with name '$name'");
        }

        if ($old_count === $new_count) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_no_files'), $reopen);
        }

        // the new sources are in the list now
        $reopen = $this->make_dialog(null, $plugin_cookies);
        return Action_Factory::show_title_dialog(TR::t('information'),
            TR::t('edit_list_added__2', $new_count - $old_count, count($lines)), $reopen);
    }

    /**
     * @param object $user_input
     * @return array|null error dialog, null on success
     */
    protected function do_export_xmltv_sources($user_input)
    {
        $list_sources = '';
        $sources = $this->plugin->get_xmltv_sources(XMLTV_SOURCE_EXTERNAL);
        foreach ($sources as $source) {
            $name = safe_get_value($source, PARAM_NAME);
            $link = safe_get_value($source, PARAM_URI);
            $list_sources .= "$name@$link" . PHP_EOL;
        }

        if (empty($list_sources)) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_empty_export_list'), $this->make_reopen_action());
        }

        $folder_screen = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
        $path = $folder_screen->{PARAM_FILEPATH} . '/' . $folder_screen->{Starnet_Folder_Screen::PARAM_ADD_PARAMS};
        if (!smb_tree::put_file_contents($path, $list_sources)) {
            hd_debug_print("Can't write the export file: $path");
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_copy'), $this->make_reopen_action());
        }
        return null;
    }

    /**
     * @param string $id
     * @return array|null
     */
    protected function do_show_xmltv_info($id)
    {
        $cached_xmltv_file = $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$id.xmltv";
        $locked = Epg_Manager_Xmltv::is_index_locked($id, INDEXING_ALL);
        if ($locked || !file_exists($cached_xmltv_file)) {
            return Action_Factory::show_error(false, TR::t('edit_list_xmltv_not_ready'));
        }

        $params = $this->plugin->get_xmltv_source_parameters($id, true);
        if (empty($params)) {
            $params = $this->plugin->get_xmltv_source_parameters($id, false);
        }

        if (empty($params)) {
            hd_debug_print("xmltv source not found!", true);
            return null;
        }

        if ($params[COLUMN_CACHE] === 'auto') {
            $cache = TR::t('auto');
        } else {
            $cache = TR::t('days__1', $params[COLUMN_CACHE]);
        }

        $defs = array();
        Control_Factory::add_smart_label($defs,
            sprintf("<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s</text>",
                DEF_LABEL_TEXT_COLOR_GOLD, TR::t('name'),
                DEF_LABEL_TEXT_COLOR_WHITE, $params[COLUMN_NAME]),
            -30
        );
        Control_Factory::add_smart_label($defs, 
            sprintf("<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s</text>",
                DEF_LABEL_TEXT_COLOR_GOLD, TR::t('url'),
                DEF_LABEL_TEXT_COLOR_WHITE, $params[COLUMN_URI]),
            -30
        );
        Control_Factory::add_smart_label($defs, 
            sprintf("<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s</text>",
                DEF_LABEL_TEXT_COLOR_GOLD, TR::t('cache'),
                DEF_LABEL_TEXT_COLOR_WHITE, $cache),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf("<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s</text>",
                DEF_LABEL_TEXT_COLOR_GOLD, TR::t('download_date'),
                DEF_LABEL_TEXT_COLOR_WHITE, date('Y-m-d H:i', filemtime($cached_xmltv_file))),
            -30
        );

        Control_Factory::add_vgap($defs, 30);

        $stat = Epg_Manager_Xmltv::get_stat($params);
        if (!empty($stat)) {
            $sec = TR::load('sec');
            $fmt = '<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s (%s %s)</text>';

            $str = sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('download_time'),
                DEF_LABEL_TEXT_COLOR_WHITE, format_size($stat['download_size']), $stat['download'], $sec);
            Control_Factory::add_smart_label($defs, $str, -30);

            $fmt = '<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s -> %s (%s %s)</text>';
            $str = sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('unpack_time'),
                DEF_LABEL_TEXT_COLOR_WHITE, format_size($stat['download_size']), format_size($stat['unpack_size']), $stat['unpack'], $sec);
            Control_Factory::add_smart_label($defs, $str, -30);

            $fmt = '<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s %s</text>';
            Control_Factory::add_smart_label($defs,
                sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::t('index_channels_time'),
                    DEF_LABEL_TEXT_COLOR_WHITE, $stat['channels'], $sec),
                -30
            );
            Control_Factory::add_smart_label($defs,
                sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::t('index_entries_time'),
                    DEF_LABEL_TEXT_COLOR_WHITE, $stat['entries'], $sec),
                -30
            );

            $total = 0;
            foreach (array('download', 'unpack', 'channels', 'entries') as $name) {
                $total += $stat[$name];
            }
            Control_Factory::add_smart_label($defs, 
                sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::t('total_time'), DEF_LABEL_TEXT_COLOR_WHITE, $total, $sec),
                -30
            );
            Control_Factory::add_vgap($defs, 30);
        }

        $indexes = Epg_Manager_Xmltv::get_indexes_info($params);
        $fmt = '<gap width=0/><text color=%s size=small>%s:</text><gap width=20/><text color=%s size=small>%s</text>';
        foreach ($indexes as $index => $cnt) {
            $cnt = ($cnt !== -1) ? $cnt : TR::load('err_error_no_data');
            $name = TR::load($index);
            Control_Factory::add_smart_label($defs,
                sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, $name, DEF_LABEL_TEXT_COLOR_WHITE, $cnt),
                -30);
        }

        Control_Factory::add_vgap($defs, 30);
        Control_Factory::add_ok_button($defs, true);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('xmltv_info_dlg'));
    }

    /**
     * @param string|null $xmltv_id
     * @return array|null
     */
    protected function do_check_epg_ids($xmltv_id)
    {
        if (!$this->plugin->is_channels_loaded()) {
            return null;
        }

        if (empty($xmltv_id)) {
            $selected_sources = $this->plugin->get_selected_xmltv_ids();
        } else {
            $selected_sources[] = $xmltv_id;
        }

        $pl_epg_info = $this->plugin->get_playlist_epg_info();

        $source_names = array();
        $search_epg_id = array();
        $search_aliases = array();
        $found = array();
        foreach ($selected_sources as $hash) {
            $cached_xmltv_file = $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$hash.xmltv";
            $locked = Epg_Manager_Xmltv::is_index_locked($hash, INDEXING_ALL);
            if ($locked || !file_exists($cached_xmltv_file)) {
                continue;
            }

            $params = $this->plugin->get_xmltv_source_parameters($hash, true);
            if (empty($params)) {
                $params = $this->plugin->get_xmltv_source_parameters($hash, false);
            }
            $source_names[] = $params[COLUMN_NAME];

            $source_ids = Epg_Manager_Xmltv::get_all_xmltv_ids($params);
            $search_epg_id = array_merge($search_epg_id, $source_ids[COLUMN_EPG_ID]);
            // flipped once: this is every playlist channel against every id in
            // the source, so in_array() here is channels * ids per source
            $epg_id_map = array_flip($source_ids[COLUMN_EPG_ID]);
            foreach ($pl_epg_info as $info) {
                if (isset($epg_id_map[$info[COLUMN_EPG_ID]])) {
                    $found[] = $info[COLUMN_CHANNEL_ID];
                }
            }

            $aliases = $source_ids[COLUMN_EPG_ALIASES];
            $search_aliases = array_merge($search_aliases, $aliases);
            $alias_map = array_flip($aliases);
            foreach ($pl_epg_info as $info) {
                if (isset($alias_map[to_lower($info[COLUMN_TITLE])])) {
                    $found[] = $info[COLUMN_CHANNEL_ID];
                }
                if (isset($alias_map[to_lower($info[COLUMN_TVG_NAME])])) {
                    $found[] = $info[COLUMN_CHANNEL_ID];
                }
            }
        }

        $total_channels = count($pl_epg_info);
        $found_channels = count(array_unique($found));
        $pl_epg_ids_cnt = count(array_unique(array_filter(extract_column($pl_epg_info, COLUMN_EPG_ID))));
        $pl_epg_aliases_cnt = count(array_merge(
            array_filter(extract_column($pl_epg_info, COLUMN_TITLE)),
            array_filter(extract_column($pl_epg_info, COLUMN_TVG_NAME))
        ));

        $search_epg_id_cnt = count(array_unique($search_epg_id));
        $search_aliases_cnt = count(array_unique($search_aliases));

        $defs = array();
        $fmt = '<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s</text>';

        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('channels_total'),
                DEF_LABEL_TEXT_COLOR_WHITE, $total_channels),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('playlist_epg_id'),
                DEF_LABEL_TEXT_COLOR_WHITE, $pl_epg_ids_cnt),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('playlist_channel_names'),
                DEF_LABEL_TEXT_COLOR_WHITE, $pl_epg_aliases_cnt),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('known_search_id'),
                DEF_LABEL_TEXT_COLOR_WHITE, $search_epg_id_cnt),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('known_aliases'),
                DEF_LABEL_TEXT_COLOR_WHITE, $search_aliases_cnt),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('found_epg'),
                DEF_LABEL_TEXT_COLOR_WHITE, $found_channels),
            -30
        );
        Control_Factory::add_smart_label($defs,
            sprintf($fmt, DEF_LABEL_TEXT_COLOR_GOLD, TR::load('search_in'),
                DEF_LABEL_TEXT_COLOR_WHITE, implode(', ', $source_names)),
            -30
        );

        Control_Factory::add_vgap($defs, 30);
        Control_Factory::add_ok_button($defs, true);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('epg_check_dlg'));
    }
}
