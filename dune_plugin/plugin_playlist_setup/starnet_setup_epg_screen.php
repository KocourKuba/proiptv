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

require_once 'lib/abstract_controls_screen.php';
require_once 'lib/user_input_handler.php';
require_once 'lib/epg/epg_manager_json.php';

///////////////////////////////////////////////////////////////////////////

class Starnet_Setup_Epg_Screen extends Abstract_Controls_Screen
{
    const ID = 'epg_setup';

    const CONTROL_ITEMS_CLEAR_EPG_CACHE = 'clear_epg_cache';

    ///////////////////////////////////////////////////////////////////////

    /**
     * The EPG settings belong to the playlist being edited, not always to the active one
     *
     * @param string $parent_id
     * @param int $return_index
     * @param string|null $playlist_id null - the active playlist
     * @return false|string
     */
    public static function make_controls_media_url_str($parent_id, $return_index = -1, $playlist_id = null)
    {
        return MediaURL::encode(
            array(
                PARAM_SCREEN_ID => static::ID,
                PARAM_SOURCE_WINDOW_ID => $parent_id,
                PARAM_RETURN_INDEX => $return_index,
                PARAM_PLAYLIST_ID => $playlist_id
            )
        );
    }

    /**
     * EPG dialog defs
     * @return array
     */
    protected function do_get_control_defs($media_url = null, &$plugin_cookies = null)
    {
        hd_debug_print(null, true);

        $defs = array();

        //////////////////////////////////////
        // Plugin name
        $this->plugin->create_setup_header($defs);

        $params = array();
        //////////////////////////////////////
        // EPG cache engine

        $engine = $this->plugin->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);
        $engine_variants[ENGINE_JSON] = TR::t('setup_epg_cache_json');
        $engine_variants[ENGINE_XMLTV] = TR::t('setup_epg_cache_xmltv');
        $engine_variants[ENGINE_COMBINED] = TR::t('setup_epg_cache_combined');

        Control_Factory::add_combobox($defs, $this, PARAM_EPG_CACHE_ENGINE,
            TR::t('setup_epg_cache_engine'), $engine,
            $engine_variants, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);

        //////////////////////////////////////
        // ext epg
        if (is_ext_epg_supported()) {
            $ext_epg = $this->plugin->get_setting(PARAM_SHOW_EXT_EPG, SwitchOnOff::on);
            Control_Factory::add_image_button($defs, $this, PARAM_SHOW_EXT_EPG,
                TR::t('setup_ext_epg'), SwitchOnOff::translate($ext_epg), SwitchOnOff::to_image($ext_epg));
        }

        //////////////////////////////////////
        // clear epg cache
        Control_Factory::add_image_button($defs, $this, self::CONTROL_ITEMS_CLEAR_EPG_CACHE,
            TR::t('entry_epg_cache_clear'), TR::t('clear'), get_image_path('remove.png'));

        //////////////////////////////////////
        // Fake EPG
        $fake_epg = $this->plugin->get_setting(PARAM_FAKE_EPG, SwitchOnOff::off);
        Control_Factory::add_image_button($defs, $this, PARAM_FAKE_EPG,
            TR::t('entry_epg_fake'), SwitchOnOff::translate($fake_epg), SwitchOnOff::to_image($fake_epg));

        return $defs;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $control_id = $user_input->control_id;
        switch ($control_id) {
            case GUI_EVENT_KEY_TOP_MENU:
            case GUI_EVENT_KEY_RETURN:
                $parent_media_url = MediaURL::decode($user_input->parent_media_url);
                return self::make_return_action($parent_media_url);

            case PARAM_SHOW_EXT_EPG:
                $this->plugin->toggle_setting($control_id, true);
                break;

            case PARAM_EPG_CACHE_ENGINE:
                $post_action = User_Input_Handler_Registry::create_action($this, ACTION_RELOAD);
                $val = $user_input->{$control_id};
                $active_sources = $this->plugin->get_selected_xmltv_ids();
                if (empty($active_sources) && ($val === ENGINE_XMLTV || $val === ENGINE_COMBINED)) {
                    $post_action = Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_no_xmltv_sources'), $post_action);
                }
                $this->plugin->set_setting($control_id, $val);
                return $post_action;

            case self::CONTROL_ITEMS_CLEAR_EPG_CACHE:
                $engine = $this->plugin->get_setting(PARAM_EPG_CACHE_ENGINE, ENGINE_XMLTV);

                if ($engine === ENGINE_JSON) {
                    foreach ($this->plugin->get_selected_json_sources() as $id) {
                        Epg_Manager_Json::clear_epg_files(Hashed_Array::hash($id));
                    }
                } else if ($engine === ENGINE_XMLTV) {
                    foreach ($this->plugin->get_selected_xmltv_ids() as $id) {
                        Epg_Manager_Xmltv::clear_epg_files($id);
                    }
                } else if ($engine === ENGINE_COMBINED) {
                    foreach ($this->plugin->get_selected_json_sources() as $id) {
                        Epg_Manager_Json::clear_epg_files(Hashed_Array::hash($id));
                    }
                    foreach ($this->plugin->get_selected_xmltv_ids() as $id) {
                        Epg_Manager_Xmltv::clear_epg_files($id);
                    }
                }
                $this->plugin->reset_channels();
                $actions[] = Action_Factory::show_title_dialog(TR::t('information'), TR::t('entry_epg_cache_cleared'));
                $actions[] = Action_Factory::reset_controls($this->do_get_control_defs());
                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                return Action_Factory::composite($actions);

            case PARAM_FAKE_EPG:
                $this->plugin->toggle_setting($control_id, false);
                break;

            case ACTION_RELOAD:
                hd_debug_print(ACTION_RELOAD);
                $parent_media_url = MediaURL::decode($user_input->parent_media_url);
                $playlist_id = safe_get_value($parent_media_url, PARAM_PLAYLIST_ID);
                if (!empty($playlist_id) && $playlist_id !== $this->plugin->get_active_playlist_id()) {
                    // another playlist is edited: the new engine is used when it is loaded. load_channels() would
                    // load the active playlist and switch the settings away from the edited one.
                    return Action_Factory::reset_controls($this->do_get_control_defs());
                }

                if ($this->plugin->load_channels($plugin_cookies)) {
                    $actions[] = Action_Factory::reset_controls($this->do_get_control_defs());
                } else {
                    $actions[] = Action_Factory::show_title_dialog(TR::t('err_load_playlist'), Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST));
                }

                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                return Action_Factory::composite($actions);
        }

        return Action_Factory::reset_controls($this->do_get_control_defs());
    }
}
