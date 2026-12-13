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
 * Dialog of the Internet EPG sources (json presets) of the active playlist (see Abstract_Sources_Dialog).
 * CLEAR clears the cache of the focused source.
 */
class Starnet_Json_Sources_Dialog extends Abstract_Sources_Dialog
{
    const ID = 'json_sources_dialog';

    const CONTROL_CACHE_TIME = 'cache_time';
    const CONTROL_DOMAIN = 'domain';

    ///////////////////////////////////////////////////////////////////////
    // Abstract_Sources_Dialog

    /**
     * @inheritDoc
     */
    protected function get_title()
    {
        return TR::t('setup_edit_json_list');
    }

    /**
     * @inheritDoc
     */
    protected function get_all_ids()
    {
        return $this->plugin->get_config_presets()->get_keys();
    }

    /**
     * @inheritDoc
     */
    protected function get_selected_ids()
    {
        return $this->plugin->get_selected_json_sources();
    }

    /**
     * @inheritDoc
     */
    protected function set_selected_ids($ids)
    {
        $this->plugin->set_selected_json_sources($ids);
    }

    /**
     * @inheritDoc
     */
    protected function get_row_caption($id, $plugin_cookies)
    {
        $provider = $this->plugin->get_active_provider();
        $provider_presets = empty($provider) ? array() : $provider->get_provider_epg_preset_names();
        $icon = self::get_icon($id, $this->plugin->get_config_presets()->get($id), $provider_presets);

        $files = glob($this->plugin->get_parameter(PARAM_EPG_JSON_CACHE_PATH) . Hashed_Array::hash($id) . '_*.json');
        $total_size = 0;
        if (!empty($files)) {
            foreach ($files as $file) {
                $total_size += filesize($file);
            }
        }

        $status = array();
        $domain = $this->plugin->get_json_source_domain($id);
        if (!empty($domain)) {
            $status[] = $domain;
        }
        if ($total_size) {
            $status[] = format_size($total_size);
        }

        return array(self::make_row_text($id, implode(', ', $status)), $icon);
    }

    /**
     * @inheritDoc
     */
    protected function get_add_caption()
    {
        return TR::t('epg_server_add');
    }

    /**
     * @inheritDoc
     */
    protected function do_add()
    {
        return $this->do_add_epg_server_dlg();
    }

    /**
     * @inheritDoc
     */
    protected function toggle_source($id, $plugin_cookies)
    {
        $params = $this->plugin->get_config_preset($id);
        $provider = $this->plugin->get_active_provider();
        if ($provider) {
            $provider_presets = $provider->get_provider_epg_preset_names();
            if (!in_array_id($id, $provider_presets) && isset($params[EPG_JSON_PRESET_PRIVATE])) {
                return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_private_epg_server'));
            }
        }

        $this->changed = true;
        if ($this->plugin->is_selected_json_source($id)) {
            $this->plugin->remove_selected_json_source($id);
        } else {
            $this->plugin->add_selected_json_source($id);
        }
        return null;
    }

    /**
     * @inheritDoc
     */
    protected function add_menu_items(&$menu_items, $id)
    {
        if ($this->plugin->is_channels_loaded()) {
            $check_items = array();
            if ($id !== null && Epg_Manager_Json::is_proiptv_epg_preset($this->plugin->get_config_preset($id))) {
                $check_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CHECK_EPG,
                    TR::t('entry_epg_check_ids'), 'search.png', array(self::PARAM_SOURCE_ID => $id));
            }

            foreach ($this->plugin->get_selected_json_sources() as $selected_source) {
                if (Epg_Manager_Json::is_proiptv_epg_preset($this->plugin->get_config_preset($selected_source))) {
                    $check_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CHECK_SELECTED_EPG,
                        TR::t('entry_epg_selected_check_ids'), 'search.png');
                    break;
                }
            }

            if (!empty($check_items)) {
                if (!empty($menu_items)) {
                    $menu_items[] = Control_Factory::menu_separator();
                }
                $menu_items = array_merge($menu_items, $check_items);
            }
        }

        if (!empty($menu_items)) {
            $menu_items[] = Control_Factory::menu_separator();
        }
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ADD_EPG_SERVER_DLG,
            TR::t('epg_server_add'), 'add.png');
        $config_preset = $id === null ? null : $this->plugin->get_config_preset($id);
        if (!empty($config_preset[EPG_JSON_SERVER])) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_REMOVE_EPG_SERVER,
                TR::t('epg_server_remove__1', Default_Dune_Plugin::get_epg_server_name($config_preset[EPG_JSON_SERVER])),
                'remove.png', array(self::PARAM_SOURCE_ID => $id));
        }

        $menu_items[] = Control_Factory::menu_separator();
        if ($id !== null) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CLEAR_CACHE,
                TR::t('entry_epg_cache_clear_menu'), 'brush.png', array(self::PARAM_SOURCE_ID => $id));
        }
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_CALL_CLEAR_ALL_EPG,
            TR::t('entry_epg_cache_clear_all'), 'brush.png');
    }

    /**
     * @inheritDoc
     */
    protected function do_edit($id)
    {
        return $this->do_edit_settings_dlg($id);
    }

    /**
     * @inheritDoc
     */
    protected function get_extra_key_actions()
    {
        return array(
            GUI_EVENT_KEY_CLEAR => User_Input_Handler_Registry::create_action($this, ACTION_CLEAR_CACHE),
        );
    }

    ///////////////////////////////////////////////////////////////////////
    // User_Input_Handler interface

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $this->ensure_plugin_loaded($plugin_cookies);
        switch ($user_input->control_id) {
            case ACTION_EDIT_JSON_SETTINGS_DLG_APPLY:
                $id = $this->get_source_id($user_input);
                if ($id === null) {
                    return null;
                }
                if (isset($user_input->{self::CONTROL_DOMAIN})) {
                    $this->plugin->set_json_source_domain($id, $user_input->{self::CONTROL_DOMAIN});
                }
                if (isset($user_input->{self::CONTROL_CACHE_TIME})) {
                    $this->plugin->set_json_source_cache($id, $user_input->{self::CONTROL_CACHE_TIME});
                }
                if ($this->plugin->is_selected_json_source($id)) {
                    $this->changed = true;
                }
                return $this->reset_dialog($id, $plugin_cookies);

            case ACTION_CLEAR_CACHE:
                $id = $this->get_source_id($user_input);
                if ($id === null) {
                    return null;
                }
                Epg_Manager_Json::clear_epg_files(Hashed_Array::hash($id));
                return $this->reset_dialog($id, $plugin_cookies);

            case ACTION_CALL_CLEAR_ALL_EPG:
                Epg_Manager_Json::clear_epg_files();
                return $this->reset_dialog_keep_focus($user_input, $plugin_cookies);

            case ACTION_CHECK_EPG:
                $id = $this->get_source_id($user_input);
                return $id === null ? null : $this->do_check_epg_ids(array($id));

            case ACTION_CHECK_SELECTED_EPG:
                return $this->do_check_epg_ids($this->plugin->get_selected_json_sources());

            case ACTION_ADD_EPG_SERVER_DLG:
                return $this->do_add_epg_server_dlg();

            case ACTION_ADD_EPG_SERVER_DLG_APPLY:
                $url = trim($user_input->{CONTROL_URL_PATH});
                if (!is_proto_http($url)) {
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_incorrect_url'));
                }

                $url = Default_Dune_Plugin::make_epg_presets_url($url);
                if (!$this->plugin->add_epg_json_server($url)) {
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_epg_server_presets__1', $url));
                }
                return $this->reset_dialog(null, $plugin_cookies);

            case ACTION_REMOVE_EPG_SERVER:
                $id = $this->get_source_id($user_input);
                $config_preset = $id === null ? null : $this->plugin->get_config_preset($id);
                if (!empty($config_preset[EPG_JSON_SERVER])) {
                    $this->changed = true;
                    $this->plugin->remove_epg_json_server($config_preset[EPG_JSON_SERVER]);
                }
                return $this->reset_dialog(null, $plugin_cookies);
        }

        return parent::handle_user_input($user_input, $plugin_cookies);
    }

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// Protected methods

    /**
     * @param array $selected_sources
     * @return array|null
     */
    protected function do_check_epg_ids($selected_sources)
    {
        if (empty($selected_sources)) {
            return null;
        }

        $pl_epg_info = $this->plugin->get_playlist_epg_info();

        $source_names = array();
        $search_epg_id = array();
        $search_aliases = array();
        $found = array();
        foreach ($selected_sources as $source) {
            $config_preset = $this->plugin->get_config_preset($source);
            if (!Epg_Manager_Json::is_proiptv_epg_preset($config_preset)
                || !Epg_Manager_Json::load_channels_info($config_preset)) {
                continue;
            }

            $source_names[] = $source;
            $source_ids = Epg_Manager_Json::get_channels_info($config_preset);
            if (isset($source_ids[COLUMN_EPG_ID])) {
                $search_epg_id = array_merge($search_epg_id, $source_ids[COLUMN_EPG_ID]);
                // flipped once: this is every playlist channel against every id
                // in the source, so in_array() here is channels * ids per source
                $epg_id_map = array_flip($source_ids[COLUMN_EPG_ID]);
                foreach ($pl_epg_info as $info) {
                    if (isset($epg_id_map[$info[COLUMN_EPG_ID]])) {
                        $found[] = $info[COLUMN_CHANNEL_ID];
                    }
                }
            }

            if (isset($source_ids[COLUMN_EPG_ALIASES])) {
                $ids = array_keys($source_ids[COLUMN_EPG_ALIASES]);
                $search_aliases = array_merge($search_aliases, $ids);
                $alias_map = array_flip($ids);
                foreach ($pl_epg_info as $info) {
                    if (isset($alias_map[to_lower($info[COLUMN_TITLE])])) {
                        $found[] = $info[COLUMN_CHANNEL_ID];
                    }
                    if (isset($alias_map[to_lower($info[COLUMN_TVG_NAME])])) {
                        $found[] = $info[COLUMN_CHANNEL_ID];
                    }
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

    /**
     * Dialog to add EPG server created by proiptv-epg-converter
     *
     * @return array|null
     */
    protected function do_add_epg_server_dlg()
    {
        hd_debug_print(null, true);

        $defs = array();
        Control_Factory::add_vgap($defs, 20);

        Control_Factory::add_label($defs, '', TR::t('epg_server_url'), -10);
        Control_Factory::add_text_field($defs, $this, CONTROL_URL_PATH, '', 'http://',
            false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH);

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_ADD_EPG_SERVER_DLG_APPLY, TR::t('ok'));
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('epg_server_add'));
    }

    /**
     * @param string $id
     * @return array|null
     */
    protected function do_edit_settings_dlg($id)
    {
        hd_debug_print(null, true);
        hd_debug_print("ID: $id", true);

        $preset = $this->plugin->get_config_preset($id);
        if (empty($preset)) {
            return null;
        }

        $cache_time = $this->plugin->get_json_source_cache($id);
        $cache_time = empty($cache_time) ? 3 : $cache_time;

        $defs = array();
        Control_Factory::add_vgap($defs, 20);

        foreach (array(1, 2, 3, 6, 8, 12, 24, 48, 72, 96, 120, 144, 168) as $hour) {
            $caching_range[$hour] = TR::t('setup_cache_time_h__1', $hour);
        }
        Control_Factory::add_label($defs, '', TR::t('setup_cache_time_epg'), -10);
        Control_Factory::add_combobox($defs, $this, self::CONTROL_CACHE_TIME, '', $cache_time,
            $caching_range, Control_Factory::DLG_CONTROLS_WIDTH);

        if (!empty($preset[EPG_JSON_PRESET_DOMAINS])) {
            $domain = $this->plugin->get_json_source_domain($id);
            $domain = empty($domain) ? current(array_keys($preset[EPG_JSON_PRESET_DOMAINS])) : $domain;
            Control_Factory::add_label($defs, '', TR::t('api_domain'), -10);
            Control_Factory::add_combobox($defs, $this, self::CONTROL_DOMAIN, '', $domain,
                $preset[EPG_JSON_PRESET_DOMAINS], Control_Factory::DLG_CONTROLS_WIDTH);
        }

        Control_Factory::add_vgap($defs, 50);
        Control_Factory::add_close_dialog_and_apply_button($defs, $this, ACTION_EDIT_JSON_SETTINGS_DLG_APPLY, TR::t('ok'),
            array(self::PARAM_SOURCE_ID => $id));
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);

        return Action_Factory::show_dialog($defs, TR::t('edit_list_edit_item'));
    }

    /**
     * @param string $id
     * @param array $item
     * @param array $provider_presets
     * @return string
     */
    public static function get_icon($id, $item, $provider_presets)
    {
        if (in_array_id($id, $provider_presets) !== false) {
            $icon = get_image_path('engine2.png');
        } else if (isset($item[EPG_JSON_PRESET_PRIVATE])) {
            $icon = get_image_path('key.png');
        } else if (isset($item[EPG_JSON_SERVER])) {
            $icon = get_image_path('web.png');
        } else {
            $icon = get_image_path('link.png');
        }

        return $icon;
    }
}
