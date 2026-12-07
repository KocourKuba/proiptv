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

class Starnet_Edit_Xmltv_List_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'edit_xmltv_list';

    const SCREEN_EDIT_XMLTV_LIST = 'xmltv_list';
    const ACTION_FILE_TEXT_LIST = 'text_list_file';

    const ACTION_REMOVE_ITEM_DLG_APPLY = 'remove_item_apply';
    const ACTION_CHOOSE_FOLDER = 'choose_folder';
    const ACTION_CONFIRM_CLEAR_DLG_APPLY = 'clear_apply_dlg';

    const CONTROL_CACHE_TIME = 'cache_time';

    const REFRESH_TIMER = 1000;

    ///////////////////////////////////////////////////////////////////////

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        return $this->do_get_action_map();
    }

    /**
     * @return array
     */
    protected function do_get_action_map()
    {
        hd_debug_print(null, true);

        $action_return = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN);

        $selected_first = $this->plugin->get_bool_parameter(PARAM_SELECTED_XMLTV_FIRST, false);
        $name = $selected_first ? TR::t('epg_selected_in_place') : TR::t('epg_selected_first');
        $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this, ACTION_SORT, $name);
        $actions[GUI_EVENT_KEY_D_BLUE] = User_Input_Handler_Registry::create_action($this, ACTION_EDIT_XMLTV_SETTINGS, TR::t('edit'));

        $actions[GUI_EVENT_KEY_RETURN] = $action_return;
        $actions[GUI_EVENT_KEY_TOP_MENU] = $action_return;
        $actions[GUI_EVENT_KEY_ENTER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER, TR::t('select'));
        $actions[GUI_EVENT_KEY_PLAY] = User_Input_Handler_Registry::create_action($this, ACTION_INDEX_EPG);
        $actions[GUI_EVENT_KEY_STOP] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_STOP);
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);
        $actions[GUI_EVENT_KEY_CLEAR] = User_Input_Handler_Registry::create_action($this, ACTION_CLEAR_CACHE);
        $actions[GUI_EVENT_TIMER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER);
        $actions[GUI_EVENT_KEY_INFO] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_INFO);
        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $selected_id = isset($user_input->selected_media_url) ? MediaURL::decode($user_input->selected_media_url)->id : 0;

        $parent_media_url = MediaURL::decode($user_input->parent_media_url);
        $sel_idx = $user_input->sel_ndx;

        switch ($user_input->control_id) {
            case GUI_EVENT_KEY_RETURN:
                $actions[] = Action_Factory::close_and_run();
                if ($this->force_parent_reload && isset($parent_media_url->{PARAM_SOURCE_WINDOW_ID}, $parent_media_url->{PARAM_END_ACTION})) {
                    $this->force_parent_reload = false;
                    $source_window = safe_get_value($parent_media_url, PARAM_SOURCE_WINDOW_ID);
                    $end_action = safe_get_value($parent_media_url, PARAM_END_ACTION);
                    hd_debug_print("Force parent reload: $source_window action: $end_action", true);

                    if ($source_window === Starnet_Entry_Handler::ID) {
                        $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                    } else {
                        $actions[] = User_Input_Handler_Registry::create_screen_action($source_window, $end_action);
                    }
                }

                return Action_Factory::composite($actions);

            case GUI_EVENT_KEY_ENTER:
                $this->force_parent_reload = true;
                if ($this->plugin->is_selected_xmltv_id($selected_id)) {
                    $this->plugin->remove_selected_xmltv_id($selected_id);
                    $run = false;
                } else {
                    $this->plugin->add_selected_xmltv_id($selected_id);
                    $run = true;
                }

                Epg_Manager_Xmltv::update_active_sources($this->plugin->get_active_sources());
                if (!$run) break;

                $cached_xmltv_file = $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$selected_id.xmltv";
                if (file_exists($cached_xmltv_file)) break;

                return User_Input_Handler_Registry::create_action($this, ACTION_INDEX_EPG, null, array(PARAM_HASH => $selected_id));

            case GUI_EVENT_TIMER:
                // is_indexing_poll_needed() keeps the timer a few ticks after the last lock: the indexing
                // script writes its done marker after the locks are removed
                $poll = $this->plugin->is_indexing_poll_needed();
                if ($poll || isset($plugin_cookies->ticker)) {
                    $actions[] = Action_Factory::change_behaviour($this->do_get_action_map(), self::REFRESH_TIMER);
                }

                $actions[] = Action_Factory::update_regular_folder($this->get_folder_range($parent_media_url, 0, $plugin_cookies), true);

                // the end of background indexing, see Epg_Manager_Xmltv::notify_indexing_done()
                $done_action = $this->plugin->get_indexing_done_actions($plugin_cookies);
                if ($done_action !== null) {
                    $actions[] = $done_action;
                }

                return Action_Factory::composite($actions);

            case GUI_EVENT_KEY_INFO:
                return $this->do_show_xmltv_info($selected_id);

            case ACTION_EDIT_XMLTV_SETTINGS:
                /** @var Named_Storage $item */
                hd_debug_print('item: ' . $selected_id, true);

                $source = XMLTV_SOURCE_PLAYLIST;
                $item = $this->plugin->get_xmltv_source_parameters($selected_id, true);
                if (empty($item)) {
                    $source = XMLTV_SOURCE_EXTERNAL;
                    $item = $this->plugin->get_xmltv_source_parameters($selected_id, false);
                }

                if (!empty($item)) {
                    hd_debug_print("source: $source, item: " . json_format_unescaped($item), true);
                    return $this->do_edit_url_dlg($source, $selected_id);
                }
                return null;

            case GUI_EVENT_KEY_STOP:
                if (Epg_Manager_Xmltv::is_index_locked($selected_id, INDEXING_ALL)) {
                    Epg_Manager_Xmltv::clear_epg_files($selected_id);
                }
                return Action_Factory::change_behaviour($this->do_get_action_map());

            case ACTION_INDEX_EPG:
                // an action posted after a change of the list brings its source: the cursor may stand on
                // another one by then (the list is reloaded and can be reordered)
                $index_id = isset($user_input->{PARAM_HASH}) ? $user_input->{PARAM_HASH} : $selected_id;
                Epg_Manager_Xmltv::clear_epg_files($index_id);
                $selected_sources = $this->plugin->get_selected_xmltv_ids();
                if (in_array_id($index_id, $selected_sources)) {
                    $this->force_parent_reload = true;
                }

                $bg_indexing_runs = $this->plugin->run_bg_epg_indexing($index_id, INDEXING_ALL, true);
                if ($bg_indexing_runs || isset($plugin_cookies->ticker)) {
                    hd_debug_print('Run timer', true);
                    $plugin_cookies->ticker = 1;
                    return Action_Factory::change_behaviour($this->do_get_action_map(), self::REFRESH_TIMER);
                }
                break;

            case ACTION_CLEAR_CACHE:
            case ACTION_CALL_CLEAR_ALL_EPG:
                Epg_Manager_Xmltv::clear_epg_files($user_input->control_id === ACTION_CLEAR_CACHE ? $selected_id : null);
                $selected_sources = $this->plugin->get_selected_xmltv_ids();
                if (in_array_id($selected_id, $selected_sources)) {
                    $this->force_parent_reload = true;
                    $this->plugin->reset_channels_loaded();
                }
                break;

            case ACTION_ITEM_DELETE:
                return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_msg'), $this, self::ACTION_REMOVE_ITEM_DLG_APPLY);

            case self::ACTION_REMOVE_ITEM_DLG_APPLY:
                hd_debug_print(null, true);
                $params = $this->plugin->get_xmltv_source_parameters($selected_id, false);
                if (empty($params)) {
                    hd_debug_print("remove xmltv source: $selected_id", true);
                    return Action_Factory::show_error(false, TR::t('edit_list_title_cant_delete'));
                }

                Epg_Manager_Xmltv::clear_epg_files($selected_id);
                $this->plugin->remove_xmltv_source($selected_id, false);
                $this->plugin->cleanup_active_xmltv_source();
                $this->force_parent_reload = true;
                break;

            case GUI_EVENT_KEY_POPUP_MENU:
                return $this->create_popup_menu($selected_id);

            case ACTION_CONFIRM_CLEAR_DLG_APPLY:
                if ($this->plugin->get_xmltv_epg_manager() === null) break;

                foreach ($this->plugin->get_xmltv_sources_hashes(XMLTV_SOURCE_EXTERNAL) as $hash) {
                    Epg_Manager_Xmltv::clear_epg_files($hash);
                    $this->plugin->remove_xmltv_source($hash, false);
                }
                $this->plugin->cleanup_active_xmltv_source();
                $this->force_parent_reload = true;

                if ($this->plugin->get_xmltv_sources_count(XMLTV_SOURCE_EXTERNAL)) break;

                return User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN);

            case ACTION_ADD_TO_EXTERNAL_SOURCE:
                $item = $this->plugin->get_xmltv_source_parameters($selected_id, true);
                if (!empty($item)) {
                    $this->plugin->set_xmltv_source_parameters($item, false);
                }
                break;

            case ACTION_URL_DLG_APPLY: // handle streaming settings dialog result
                return $this->apply_edit_url_dlg($user_input, $plugin_cookies);

            case ACTION_ADD_PRESET:
                $presets = $this->plugin->get_epg_xmltv_presets();
                $menu_items = array();
                foreach ($presets as $key => $preset) {
                    $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_SELECTED_PRESET, $key, null, $preset);
                }
                return Action_Factory::show_popup_menu($menu_items);

            case ACTION_ADD_SELECTED_PRESET:
                return $this->apply_add_preset($user_input, $plugin_cookies);

            case ACTION_EXPORT_APPLY_DLG:
                $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
                    array(
                        Starnet_Folder_Screen::PARAM_CHOOSE_FOLDER => ACTION_EXPORT_FOLDER_SELECTED,
                        Starnet_Folder_Screen::PARAM_ADD_PARAMS => $user_input->{CONTROL_EDIT_NAME},
                        Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => !is_limited_apk(),
                    )
                );
                return Starnet_Folder_Screen::make_chooser_action($media_url, TR::t('select_folder'));

            case ACTION_EXPORT_FOLDER_SELECTED:
                return $this->do_export_xmltv_sources($user_input);

            case ACTION_FILE_SELECTED:
                hd_debug_print(null, true);
                return $this->selected_text_file($user_input);

            case ACTION_CHECK_EPG:
                return $this->do_check_epg_ids($selected_id);

            case ACTION_CHECK_SELECTED_EPG:
                return $this->do_check_epg_ids(null);

            case ACTION_SORT:
                $this->plugin->toggle_parameter(PARAM_SELECTED_XMLTV_FIRST, false);
                $actions[] = Action_Factory::change_behaviour($this->do_get_action_map());
                $actions[] = $this->invalidate_current_folder($parent_media_url, $plugin_cookies, $sel_idx);
                return Action_Factory::composite($actions);
        }

        return $this->invalidate_current_folder($parent_media_url, $plugin_cookies, $sel_idx);
    }

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// Protected methods

    /**
     * @param string $selected_id
     * @return array|null
     */
    protected function create_popup_menu($selected_id)
    {
        hd_debug_print(null, true);

        $menu_items = array();
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, GUI_EVENT_KEY_ENTER, TR::t('select_enter'), 'check.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, GUI_EVENT_KEY_INFO, TR::t('xmltv_info_dlg'), 'info.png');

        $menu_items[] = Control_Factory::menu_separator();

        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_INDEX_EPG, TR::t('entry_index_epg'), 'settings.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CLEAR_CACHE, TR::t('entry_epg_cache_clear_menu'), 'brush.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CALL_CLEAR_ALL_EPG, TR::t('entry_epg_cache_clear_all'), 'brush.png');

        if ($this->plugin->is_channels_loaded()) {
            $menu_items[] = Control_Factory::menu_separator();
            $cached_xmltv_file = $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$selected_id.xmltv";
            $locked = Epg_Manager_Xmltv::is_index_locked($selected_id, INDEXING_ALL);
            if (!$locked && file_exists($cached_xmltv_file)) {
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    ACTION_CHECK_EPG, TR::t('entry_epg_check_ids'), 'search.png');
            }

            $selected_sources = $this->plugin->get_selected_xmltv_ids();
            $available = array();
            foreach ($selected_sources as $selected_source) {
                $cached_xmltv_file = $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$selected_source.xmltv";
                $locked = Epg_Manager_Xmltv::is_index_locked($selected_source, INDEXING_ALL);
                if (!$locked && file_exists($cached_xmltv_file)) {
                    $available[] = $selected_source;
                }
            }
            if (!empty($available)) {
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    ACTION_CHECK_SELECTED_EPG, TR::t('entry_epg_selected_check_ids'), 'search.png');
            }
        }

        $menu_items[] = Control_Factory::menu_separator();

        // Add Preset
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_PRESET, TR::t('edit_list_add_preset'), 'epg.png');

        // Add URL
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            $this->do_edit_url_dlg(XMLTV_SOURCE_EXTERNAL),
            TR::t('edit_list_add_url'), "link.png");

        // Add list file
        $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
            array(
                PARAM_EXTENSION => TEXT_FILE_PATTERN,
                Starnet_Folder_Screen::PARAM_CHOOSE_FILE => ACTION_FILE_SELECTED,
                Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => !is_limited_apk(),
                Starnet_Folder_Screen::PARAM_READ_ONLY => true,
            )
        );
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            Starnet_Folder_Screen::make_popup_chooser_action($media_url, TR::t('select_file')),
            TR::t('edit_list_import_list'), 'text_file.png'
        );

        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            $this->plugin->show_export_dialog($this, 'xmltv_sources_list.txt'), TR::t('export_list'));

        // Copy to external
        $item = $this->plugin->get_xmltv_source_parameters($selected_id, true);
        if (!empty($item)) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ADD_TO_EXTERNAL_SOURCE, TR::t('edit_list_add_to_external_source'), 'copy.png');
        }

        $menu_items[] = Control_Factory::menu_separator();

        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_DELETE, TR::t('delete'), 'remove.png');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
            Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'),
            $this, ACTION_CONFIRM_CLEAR_DLG_APPLY), TR::t('delete_all'), 'remove.png');

        return Action_Factory::show_popup_menu($menu_items);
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
                // the dialog is closed already: close_and_run() would close the list screen itself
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
        }

        $idx = $this->get_item_index($new_id);
        $actions[] = Action_Factory::change_behaviour($this->do_get_action_map());
        $actions[] = $this->invalidate_current_folder(MediaURL::decode($user_input->parent_media_url), $plugin_cookies, $idx);
        if ($new_source) {
            $actions[] = User_Input_Handler_Registry::create_action($this, ACTION_INDEX_EPG, null, array(PARAM_HASH => $new_id));
        }
        return Action_Factory::composite($actions);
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
        $idx = $this->get_item_index($id);

        $actions[] = Action_Factory::change_behaviour($this->do_get_action_map());
        $actions[] = $this->invalidate_current_folder(MediaURL::decode($user_input->parent_media_url), $plugin_cookies, $idx);
        return Action_Factory::composite($actions);
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function selected_text_file($user_input)
    {
        $parent_media_url = MediaURL::decode($user_input->parent_media_url);
        $selected_media_url = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});

        hd_debug_print('Choosed file: ' . $selected_media_url->{PARAM_FILEPATH}, true);
        $lines = readlines($selected_media_url->{PARAM_FILEPATH});
        if ($lines === false || (count($lines) === 1 && trim($lines[0]) === '')) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_empty_file'));
        }

        $old_count = $this->plugin->get_xmltv_sources_count(XMLTV_SOURCE_EXTERNAL);

        $new_count = $old_count;
        $lines[0] = trim($lines[0], "\x0B\xEF\xBB\xBF");
        foreach ($lines as $line) {
            $line = trim($line);
            hd_debug_print("Load string: '$line'", true);
            $name = $link = $hash = '';
            /** @var array $m */
            if (preg_match(HTTP_PATTERN, $line, $m)) {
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
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('edit_list_no_files'));
        }

        $actions[] = Action_Factory::show_title_dialog(TR::t('information'), TR::t('edit_list_added__2', $new_count - $old_count, count($lines)));
        $actions[] = Action_Factory::close_and_run();
        $actions[] = Action_Factory::open_folder($parent_media_url->get_media_url_string(), TR::t('setup_edit_xmltv_list'));
        return Action_Factory::composite($actions);
    }

    /**
     * @param object $user_input
     * @return array|null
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
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_empty_export_list'));
        }

        $folder_screen = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
        $path = $folder_screen->{PARAM_FILEPATH} . '/' . $folder_screen->{Starnet_Folder_Screen::PARAM_ADD_PARAMS};
        file_put_contents($path, $list_sources);
        return null;
    }

    /**
     * Ids of the sources in the order of the list rows (selected first if set), see get_all_folder_items()
     *
     * @param Hashed_Array $all_sources
     * @param array $selected_sources
     * @return array
     */
    protected function get_items_order($all_sources, $selected_sources)
    {
        $order_items = array();
        if ($this->plugin->get_bool_parameter(PARAM_SELECTED_XMLTV_FIRST, false)) {
            foreach ($selected_sources as $id) {
                $order_items[] = $id;
            }
        }

        foreach ($all_sources as $id => $item) {
            if (!in_array_id($id, $order_items)) {
                $order_items[] = $id;
            }
        }

        // a selected source can be missing from the list, a row is made only for an existing one
        $rows = array();
        foreach ($order_items as $id) {
            $item = $all_sources->get($id);
            if (!empty($item)) {
                $rows[] = $id;
            }
        }

        return $rows;
    }

    /**
     * Row of a source in the list, to put the cursor on it
     *
     * @param string $id
     * @return int -1 if not in the list
     */
    protected function get_item_index($id)
    {
        $order = $this->get_items_order($this->plugin->get_xmltv_sources(XMLTV_SOURCE_ALL), $this->plugin->get_selected_xmltv_ids());
        // keys of numeric-looking hashes come back as int: compare as strings
        $idx = array_search((string)$id, array_map('strval', $order), true);
        return $idx === false ? -1 : $idx;
    }

    /**
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $items = array();
        $epg_manager = $this->plugin->get_xmltv_epg_manager();
        if ($epg_manager === null) {
            return $items;
        }

        $sticker = Control_Factory::create_sticker(get_image_path('star_small.png'), -55, -2);
        $all_sources = $this->plugin->get_xmltv_sources(XMLTV_SOURCE_ALL);
        hd_debug_print('All XMLTV sources: ' . $all_sources, true);

        $selected_sources = $this->plugin->get_selected_xmltv_ids();
        hd_debug_print('Selected sources: ' . implode(',', $selected_sources), true);

        $has_locks = false;
        foreach ($this->get_items_order($all_sources, $selected_sources) as $key) {
            $item = $all_sources->get($key);

            $detailed_info = '';
            $order_key = false;
            $title = empty($item[PARAM_NAME]) ? $item[PARAM_URI] : $item[PARAM_NAME];
            if (empty($title)) {
                $title = "Unrecognized or bad xmltv entry";
            } else {
                $order_key = array_search_id($key, $selected_sources);
                $title = $order_key !== false ? "(" . ($order_key + 1) . ") - $title" : $title;
            }

            $cached_xmltv_file = $this->plugin->get_parameter(PARAM_EPG_CACHE_PATH) . "$key.xmltv";
            $locked = Epg_Manager_Xmltv::is_index_locked($key, INDEXING_ALL);
            if ($locked) {
                $has_locks = true;
                $title = self::get_locked_title($title, $key, $item[PARAM_URI], $cached_xmltv_file);
            } else if (file_exists($cached_xmltv_file)) {
                $check_time_file = filemtime($cached_xmltv_file);
                $dl_date = format_datetime('Y-m-d H:i', $check_time_file);
                $title = TR::t('edit_list_title_info__2', $title, $dl_date);

                $cache = safe_get_value($item, PARAM_CACHE, XMLTV_CACHE_AUTO);
                $etag = Curl_Wrapper::get_cached_etag($item[PARAM_URI]);
                if (empty($etag) && $cache === XMLTV_CACHE_AUTO) {
                    $info = TR::load('edit_list_wrong_cache_type__1', Epg_Manager_Xmltv::AUTO_CACHE_FALLBACK_DAYS);
                } else {
                    $info = TR::load('edit_list_cache_support__1', TR::load(empty($etag) ? 'no' : 'yes'));
                }

                $cache_days = Epg_Manager_Xmltv::get_cache_days($cache, $item[PARAM_URI]);
                if ($cache_days === null) {
                    $expired = TR::load('setup_epg_cache_type_auto');
                } else {
                    $max_cache_time = $check_time_file + (int)(3600 * 24 * $cache_days);
                    $expired = format_datetime('Y-m-d H:i', $max_cache_time);
                }

                $detailed_info = sprintf('%s||%s||%s||%s',
                    TR::load('url__1', $item[PARAM_URI]),
                    TR::load('edit_list_detail_info__2', $dl_date, $expired),
                    TR::load('size__1', format_size(filesize($cached_xmltv_file))),
                    $info);
            }

            if (empty($detailed_info)) {
                if (isset($item[PARAM_URI])) {
                    $detailed_info = sprintf('%s||%s',
                        TR::load('url__1', $item[PARAM_URI]),
                        TR::load('edit_list_cache_time__1', $item[PARAM_CACHE]));
                } else {
                    $detailed_info = $item[PARAM_NAME];
                }
            }

            $pl_source = $this->plugin->get_xmltv_source_parameters($key, true);
            if (empty($pl_source)) {
                $icon_file = get_image_path('link.png');
            } else {
                $ext_source = $this->plugin->get_xmltv_source_parameters($key, false);
                $icon_file = get_image_path(empty($ext_source) ? "m3u_file.png" : "both_file.png");
            }

            $icon_detailed = $icon_file;

            if ($locked) {
                $icon_file = get_image_path("refresh$plugin_cookies->ticker.png");
            }

            $items[] = array(
                PluginRegularFolderItem::media_url => MediaURL::encode(array(PARAM_SCREEN_ID => static::ID, 'id' => $key)),
                PluginRegularFolderItem::caption => $title,
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::item_sticker => ($order_key === false ? null : $sticker),
                    ViewItemParams::icon_path => $icon_file,
                    ViewItemParams::item_detailed_info => $detailed_info,
                    ViewItemParams::item_detailed_icon_path => $icon_detailed,
                ),
            );
        }

        if ($has_locks) {
            if (++$plugin_cookies->ticker > 3) {
                $plugin_cookies->ticker = 1;
            }
        } else {
            unset($plugin_cookies->ticker);
        }

        return $items;
    }

    /**
     * @inheritDoc
     */
    public function get_folder_view(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $folder_view = parent::get_folder_view($media_url, $plugin_cookies);

        $folder_view[PluginFolderView::data][PluginRegularFolderView::view_params][ViewParams::extra_content_objects] = null;
        if (!$this->plugin->get_xmltv_sources_count(XMLTV_SOURCE_ALL)) {
            $msg = is_limited_apk()
                ? TR::t('edit_list_add_prompt_apk__3', 100, 300, DEF_LABEL_TEXT_COLOR_YELLOW)
                : TR::t('edit_list_add_prompt__3', 100, 300, DEF_LABEL_TEXT_COLOR_YELLOW);
            $folder_view[PluginFolderView::data][PluginRegularFolderView::view_params][ViewParams::extra_content_objects] = $msg;
        }

        return $folder_view;
    }

    /**
     * @inheritDoc
     */
    public function get_timer()
    {
        return Action_Factory::timer(100);
    }

    /**
     * Title of a locked xmltv source with its current stage: downloading -> unpacking -> indexing.
     * Curl_Wrapper downloads into tempnam(cache dir, crc32(url) . '_curl_') and moves it to <hash>.xmltv.tmp when done,
     * then unpack_xmltv() extracts <hash>.xmltv.tmp (renamed to <hash>.xmltv.gz for gzip) into <hash>.xmltv.
     *
     * @param string $title
     * @param string $key
     * @param string $url
     * @param string $cached_xmltv_file
     * @return string
     */
    protected static function get_locked_title($title, $key, $url, $cached_xmltv_file)
    {
        if (!Epg_Manager_Xmltv::is_index_locked($key, INDEXING_DOWNLOAD)) {
            return TR::t('edit_list_title_info_index__1', $title);
        }

        if (file_exists("$cached_xmltv_file.tmp") || file_exists("$cached_xmltv_file.gz")) {
            return TR::t('edit_list_title_info_unpack__1', $title);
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

        return TR::t('edit_list_title_info_download__2', $title, format_size($downloaded));
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_LIST_1X11_INFO,
        VIEW_LIST_2X11_SMALL_INFO,
        VIEW_LIST_3X11_NO_INFO,
    );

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
