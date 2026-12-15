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

require_once 'lib/epg/ext_epg_program.php';
require_once 'lib/epfs/abstract_rows_screen.php';
require_once 'lib/epfs/rows_factory.php';
require_once 'lib/epfs/rows_json_writer.php';
require_once 'lib/gcomps_factory.php';
require_once 'lib/user_input_handler_registry.php';
require_once 'screens_vod/vod_series_card_view.php';

class Starnet_Tv_Rows_Screen extends Abstract_Rows_Screen
{
    const ID = 'rows_epfs';
    const ICON_PROP = 'icon_prop';
    const ICON_LOADING = 'icon_loading_url';
    const ICON_FAILED = 'icon_loading_failed_url';

    // the row of a search folder; its channels keep the group they came from
    const SEARCH_GROUP_ID = '##search_tv_channels##';

    /**
     * Escaping of the values in row and item ids, see row_id_escape(). strtr() with an array replaces in one pass,
     * so an escaped '%' is never decoded twice.
     */
    protected static $id_escape = array('%' => '%25', ':' => '%3A', ';' => '%3B');
    protected static $id_unescape = array('%25' => '%', '%3A' => ':', '%3B' => ';');
    const SEARCH_TEXT = 'search_text';

    ///////////////////////////////////////////////////////////////////////////

    private $clear_playback_points = false;

    private $show_caption = true;
    private $channels_in_row = 7;
    private $square_icons = false;
    private $show_continues = true;

    private $toggle_move = false;

    // the key hints of favorites are icons of this size
    const HINT_ICON_SIZE = 34;
    const HINT_GAP = 16;
    // the transparent border around the key in the image of a color key (52x50)
    const HINT_KEY_BORDER = 8;
    const HINT_KEY_GAP = 8;

    /**
     * Constants of RowsItemsParams, read once through reflection and reused.
     *
     * @var array|null
     */
    private static $rows_items_consts = null;

    /**
     * The star put on a favorite channel. Depends only on the NewUI settings,
     * so it is built once per pane rather than once per group.
     *
     * @var array|null
     */
    private $fav_stickers = null;

    /**
     * Whether produce_rows() drew a history row, which shifts where the
     * shorter part of the screen starts. Only known once the rows are built.
     *
     * @var bool
     */
    private $has_history_rows = false;

    /**
     * Result of the search that is about to open a search folder, keyed by
     * the search text, so the folder does not run the same search again.
     * Used once: a later rebuild of the folder (after hiding a channel, say)
     * has to search again to see the change.
     *
     * @var array|null
     */
    private $search_results = null;

    ///////////////////////////////////////////////////////////////////////////

    /**
     * @param string $search_text
     * @return string
     */
    public static function make_search_media_url_str($search_text)
    {
        return MediaURL::encode(array(PARAM_SCREEN_ID => static::ID, self::SEARCH_TEXT => $search_text));
    }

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

        $actions[GUI_EVENT_KEY_PLAY] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_PLAY);
        $actions[GUI_EVENT_KEY_ENTER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER);

        $actions[GUI_EVENT_KEY_A_RED] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_TOGGLE_MOVE);

        if (isset($this->toggle_move) && $this->toggle_move) {
            $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_TOP);
            $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_BOTTOM);
        } else {
            $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_UP);
            $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DOWN);
        }
        $add_to_favorite = User_Input_Handler_Registry::create_action($this, PLUGIN_FAVORITES_OP_ADD);
        $actions[GUI_EVENT_KEY_D_BLUE] = $add_to_favorite;
        $actions[GUI_EVENT_KEY_DUNE] = $add_to_favorite;
        $actions[GUI_EVENT_KEY_INFO] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_INFO);
        $actions[GUI_EVENT_KEY_CLEAR] = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DELETE);
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);
        $actions[GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE);
        $actions[GUI_EVENT_TIMER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER);

        $actions[GUI_EVENT_KEY_SELECT] = User_Input_Handler_Registry::create_action($this, ACTION_ITEMS_EDIT, null,
            array(
                CONTROL_ACTION_EDIT => Starnet_Edit_Playlists_Screen::SCREEN_EDIT_PLAYLIST,
                PARAM_PLAYLIST_ID => $this->plugin->get_active_playlist_id()
            )
        );

        if ($this->plugin->is_plugin_inited()) {
            $this->plugin->init_plugin();
            $this->plugin->add_shortcuts_handlers($this, $actions);
        }

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function get_timer()
    {
        return Action_Factory::timer(1000);
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        // Dump handled possible $user_input message for NewUI.

        //control_id => plugin_rows_info_update
        //folder_key => proiptv:proiptv
        //item_id => group_id:Общие;channel_id:204

        //selected_header => 1 - user in the leftmost list
        //selected_row_id => group_id:Общие;row_idx:0
        //selected_header_id => Общие
        //selected_title_ndx => 1
        //parent_sel_state => garbage

        //selected_header => 0 - user in selected item in row
        //selected_row_id => group_id:Общие;row_idx:0
        //selected_item_id => group_id:Общие;channel_id:204
        //selected_title_ndx => 1
        //parent_sel_state => garbage

        $is_sel_channel = false;
        if (isset($user_input->item_id)) {
            $media_url = self::row_id_decoder($user_input->item_id);
        } else if (isset($user_input->selected_item_id)) {
            $is_sel_channel = true;
            $media_url = self::row_id_decoder($user_input->selected_item_id);
        } else if (isset($user_input->selected_row_id)) {
            $media_url = self::row_id_decoder($user_input->selected_row_id);
        } else {
            $media_url = MediaURL::decode();
        }

        $control_id = $user_input->control_id;

        // php_server may have been started by the media libraries strip: the TV playlist of this process is not
        // loaded yet and the info, the popup menu, the favorites query its db. A playlist that has just failed
        // to load is not downloaded again on every key.
        if (!$this->plugin->is_channels_loaded() && !$this->plugin->is_channels_load_failed()
            && !in_array($control_id, array(GUI_EVENT_TIMER, ACTION_RELOAD, ACTION_SHORTCUT, ACTION_EMPTY))) {
            hd_debug_print("TV playlist is not loaded, it is loaded for '$control_id'");
            $this->plugin->load_channels($plugin_cookies);
        }

        // the timer of a fresh process comes before the playlist is loaded (it reloads the entry handler)
        $fav_id = $this->plugin->is_playlist_settings_open() ? $this->plugin->get_fav_id() : null;

        switch ($control_id) {
            case GUI_EVENT_TIMER:
                if (!$this->plugin->is_plugin_inited()) {
                    return User_Input_Handler_Registry::create_screen_action(Starnet_Entry_Handler::ID, ACTION_RELOAD);
                }

                $error_msg = Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST);
                $error_action = null;
                if (!empty($error_msg)) {
                    hd_debug_print("Playlist loading error: $error_msg");
                    $error_action = Action_Factory::show_title_dialog(TR::t('err_load_playlist'), $error_msg);
                }

                return $this->plugin->get_indexing_poll_actions($plugin_cookies, $this->do_get_action_map(), $error_action);

            case GUI_EVENT_KEY_PLAY:
            case GUI_EVENT_KEY_ENTER:
                $tv_play_action = Action_Factory::tv_play($media_url);

                if (isset($user_input->action_origin)) {
                    return Action_Factory::close_and_run(
                        Action_Factory::invalidate_epfs_folders($plugin_cookies, $tv_play_action)
                    );
                }

                return $tv_play_action;

            case GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE:
                if (!isset($user_input->item_id, $user_input->folder_key)) {
                    return null;
                }

                $info_children = $this->do_get_info_children($media_url);
                if ($info_children === null) {
                    // a channel that is not in the playlist any more (a removed one of the changed channels row)
                    return null;
                }
                $pass_sex = $this->plugin->get_parameter(PARAM_ADULT_PASSWORD);
                if (!$info_children['adult'] || empty($pass_sex)) {
                    $urls[] = sprintf('plugin_tv://%s/%s', get_plugin_name(), self::row_id_decoder($user_input->item_id)->get_media_url_string());
                }

                return Action_Factory::update_rows_info(
                    $user_input->folder_key,
                    $user_input->item_id,
                    $info_children['defs'],
                    empty($info_children['fanart_url']) ? "plugin_file://%shell_ext%/icons/bg1.jpg" : $info_children['fanart_url'],
                    get_image_path(PaneParams::vod_bg_url),
                    get_image_path(PaneParams::vod_mask_url),
                    empty($urls) ? array() : $urls
                );

            case GUI_EVENT_KEY_POPUP_MENU:
                return $this->create_popup_menu($user_input);

            case PLUGIN_FAVORITES_OP_ADD:
            case PLUGIN_FAVORITES_OP_REMOVE:
                if (!isset($media_url->{PARAM_GROUP_ID})) {
                    return null;
                }

                // the blue key removes the channel from the changed channels row, as in the changed channels screen
                if ($media_url->{PARAM_GROUP_ID} === TV_CHANGED_CHANNELS_GROUP_ID) {
                    if (!$is_sel_channel) {
                        return null;
                    }

                    hd_debug_print('Remove changed channel: ' . $media_url->{PARAM_CHANNEL_ID});
                    $this->plugin->remove_changed_channel($media_url->{PARAM_CHANNEL_ID});
                    return Action_Factory::invalidate_all_folders($plugin_cookies);
                }

                // a row header has no channel: nothing to add or remove
                if ((string)$media_url->{PARAM_CHANNEL_ID} === '') {
                    return null;
                }

                $is_in_favorites = $this->plugin->is_channel_in_order($fav_id, $media_url->{PARAM_CHANNEL_ID});
                $opt_type = $is_in_favorites ? PLUGIN_FAVORITES_OP_REMOVE : PLUGIN_FAVORITES_OP_ADD;
                $this->plugin->change_tv_favorites($opt_type, $media_url->{PARAM_CHANNEL_ID});
                return $this->invalidate_rows_folders($user_input, $plugin_cookies);

            case ACTION_ITEM_TOGGLE_MOVE:
                // Only the action map and the info panel depend on this flag -
                // not one row of the pane. Rebuilding the whole epfs file for
                // it costs seconds on a large playlist, so just swap the
                // behaviour. The shell keeps the info of a tile and does not redraw an info sent with a key: the
                // cleared cache makes it request the info of the focused channel again, with the key hints of the
                // new mode
                $this->toggle_move = !$this->toggle_move;
                return Action_Factory::clear_rows_info_cache(Action_Factory::change_behaviour($this->do_get_action_map()));

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
            case ACTION_ITEM_TOP:
            case ACTION_ITEM_BOTTOM:
                hd_debug_print(json_format_unescaped($media_url), true);
                $group_id = safe_get_value($media_url, PARAM_GROUP_ID);
                if ($group_id == $fav_id) {
                    $this->plugin->change_tv_favorites($control_id, $media_url->{PARAM_CHANNEL_ID});
                    return Action_Factory::invalidate_epfs_folders($plugin_cookies);
                }

                // the yellow key in a row of a regular category: the channel search
                if (($control_id === ACTION_ITEM_DOWN || $control_id === ACTION_ITEM_BOTTOM)
                    && self::is_regular_group_id($group_id, $fav_id)) {
                    return $this->plugin->new_search($this);
                }
                break;

            case ACTION_ITEM_REMOVE:
                $this->plugin->erase_tv_history($media_url->{PARAM_CHANNEL_ID});
                return Action_Factory::invalidate_epfs_folders($plugin_cookies);

            case ACTION_CONFIRM_CLEAR_DLG_APPLY:
                if ($media_url->{PARAM_GROUP_ID} === TV_HISTORY_GROUP_ID) {
                    $this->clear_playback_points = true;
                    $this->plugin->clear_tv_history();
                } else if ($media_url->{PARAM_GROUP_ID} === $fav_id) {
                    $this->plugin->change_tv_favorites(ACTION_ITEMS_CLEAR, null, $plugin_cookies);
                } else if ($media_url->{PARAM_GROUP_ID} === TV_CHANGED_CHANNELS_GROUP_ID) {
                    $this->plugin->clear_changed_channels();
                } else {
                    return null;
                }
                return Action_Factory::invalidate_all_folders($plugin_cookies);

            case ACTION_ITEM_DELETE:
                hd_debug_print('MediaURL: ' . $media_url);
                if (self::is_search_group_id($media_url->{PARAM_GROUP_ID})) break;

                if ($is_sel_channel && $media_url->{PARAM_GROUP_ID} === TV_CHANGED_CHANNELS_GROUP_ID) {
                    // CLEAR on a channel of the changed channels row clears the row, see the popup menu
                    return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'),
                        $this, ACTION_CONFIRM_CLEAR_DLG_APPLY);
                }

                if ($is_sel_channel) {
                    hd_debug_print('Hide channel: ' . $media_url->{PARAM_CHANNEL_ID});
                    $this->plugin->set_channel_visible($media_url->{PARAM_CHANNEL_ID}, false);
                } else {
                    $group_id = $media_url->{PARAM_GROUP_ID};
                    if (!self::is_regular_group_id($group_id, $fav_id)) {
                        // a special row is never hidden: hiding drops the table of the group, for the favorites the
                        // favorites themselves. The history and the changed channels are cleared after a confirmation,
                        // as from the popup menu; CLEAR does nothing on the favorites
                        if ($group_id === TV_CHANGED_CHANNELS_GROUP_ID || $group_id === TV_HISTORY_GROUP_ID) {
                            return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'),
                                $this, ACTION_CONFIRM_CLEAR_DLG_APPLY);
                        }
                        return null;
                    }
                    hd_debug_print('Hide group: ' . $media_url->{PARAM_GROUP_ID});
                    $this->plugin->set_groups_visible($media_url->{PARAM_GROUP_ID}, false);
                }

                return $this->invalidate_rows_folders($user_input, $plugin_cookies);

            case ACTION_EPG_CACHE_ENGINE:
                $menu_items = array();
                $this->plugin->epg_engine_menu_items($this, $menu_items);
                return Action_Factory::show_popup_menu($menu_items);

            case ENGINE_XMLTV:
            case ENGINE_JSON:
            case ENGINE_COMBINED:
                hd_debug_print("Selected engine: $user_input->control_id", true);
                $this->plugin->set_setting(PARAM_EPG_CACHE_ENGINE, $user_input->control_id);
                $post_action = User_Input_Handler_Registry::create_action($this, ACTION_RELOAD);
                if ($user_input->control_id === ENGINE_XMLTV || $user_input->control_id === ENGINE_COMBINED) {
                    $active_sources = $this->plugin->get_selected_xmltv_ids();
                    if (empty($active_sources)) {
                        $post_action = Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_no_xmltv_sources'), $post_action);
                    } else {
                        $this->plugin->reset_channels_loaded();
                    }
                }
                return $post_action;

            case ACTION_ITEMS_EDIT:
                // the group id, not the media url object: it is json encoded into the callback url
                return $this->plugin->do_edit_list_screen(static::ID, $user_input->{CONTROL_ACTION_EDIT},
                    safe_get_value($media_url, PARAM_GROUP_ID),
                    array(PARAM_END_ACTION => ACTION_RELOAD, PARAM_CANCEL_ACTION => ACTION_EMPTY));

            case ACTION_PLUGIN_SETTINGS:
                return $this->plugin->show_protect_settings_dialog($this,
                    Action_Factory::open_folder(Starnet_Setup_Plugin_Screen::make_controls_media_url_str(static::ID), TR::t('entry_setup'))
                );

            case ACTION_EDIT_PLAYLIST_SETTINGS:
                return $this->plugin->show_protect_settings_dialog($this,
                    Action_Factory::open_folder(Starnet_Setup_Playlist_Screen::make_controls_media_url_str(static::ID), TR::t('setup_playlist'))
                );

            case ACTION_PASSWORD_APPLY:
                return $this->plugin->apply_protect_settings_dialog($user_input);

            case ACTION_EDIT_CHANNEL_APPLY:
                $this->plugin->do_edit_channel_apply($user_input, $media_url->{PARAM_CHANNEL_ID});
                return $this->invalidate_rows_folders($user_input, $plugin_cookies);

            case ACTION_NEW_SEARCH:
                return Action_Factory::close_dialog_and_run(
                    $this->do_search($user_input->{ACTION_NEW_SEARCH}, self::is_search_folder($user_input)));

            case ACTION_INFO_DLG:
                // as on the groups screen: only a provider with the account info request has the dialog
                $provider = $this->plugin->get_active_provider();
                if (is_null($provider) || !$provider->hasApiCommand(API_COMMAND_ACCOUNT_INFO)) {
                    return null;
                }

                return $this->plugin->do_show_subscription($this);

            case ACTION_ADD_MONEY_DLG:
                return $this->plugin->do_show_add_money();

            case GUI_EVENT_KEY_INFO:
                if (!isset($media_url->{PARAM_CHANNEL_ID})) break;

                return $this->plugin->do_show_channel_info($this, $media_url->{PARAM_CHANNEL_ID}, false);

            case ACTION_SHORTCUT:
                if (!isset($user_input->{COLUMN_PLAYLIST_ID}) || $this->plugin->get_active_playlist_id() === $user_input->{COLUMN_PLAYLIST_ID}) {
                    break;
                }

                $this->plugin->set_active_playlist_id($user_input->{COLUMN_PLAYLIST_ID});
                return User_Input_Handler_Registry::create_action($this, ACTION_RELOAD);

            case ACTION_RELOAD:
                hd_debug_print('Action reload', true);
                if (!$this->plugin->load_channels($plugin_cookies, isset($user_input->{PARAM_CLEAR_PLAYLIST}))) {
                    $actions[] = Action_Factory::show_title_dialog(TR::t('err_load_playlist'), Dune_Last_Error::get_last_error(LAST_ERROR_PLAYLIST));
                }
                safe_unlink(Starnet_Epfs_Handler::get_epfs_path(Starnet_Epfs_Handler::$epf_id));
                // the strip of the media libraries depends on the playlist: invalidate_all_folders() rebuilds it and
                // asks the shell to read it again. The strip is always there (the TV item), so only its items change
                $actions[] = Action_Factory::refresh_entry_points();
                $actions[] = Action_Factory::invalidate_all_folders($plugin_cookies);
                $actions[] = Action_Factory::change_behaviour($this->do_get_action_map());
                return Action_Factory::composite($actions);

            case ACTION_REFRESH_SCREEN:
                $actions[] = Action_Factory::refresh_entry_points();
                $actions[] = Action_Factory::change_behaviour($this->do_get_action_map());
                return Action_Factory::composite($actions);

            case ACTION_EMPTY:
                break;
        }

        return null;
    }

    /**
     * @param object $plugin_cookies
     * @return array|null
     */
    public function get_folder_view_for_epf(&$plugin_cookies)
    {
        hd_debug_print(null, true);

        $this->update_new_ui_settings();

        return $this->get_folder_view(MediaURL::decode(static::ID), $plugin_cookies);
    }

    /**
     * The folder view for the epfs file with its rows left out, for
     * Rows_Json_Writer to fill in from produce_rows(). Building the pane this
     * way keeps the rows - the only part that grows with the playlist - out of
     * memory entirely.
     *
     * @param object $plugin_cookies
     * @return array|null null when there is nothing to stream, in which case
     *                    the caller should fall back to get_folder_view_for_epf()
     */
    public function get_streaming_folder_view(&$plugin_cookies)
    {
        hd_debug_print(null, true);

        $this->update_new_ui_settings();

        if ($this->plugin->is_vod_playlist() || !$this->plugin->get_sql_playlist()) {
            // those panes are a label on a gap row, not worth streaming
            return null;
        }

        // headers are only emitted when the rows are clustered, and
        // Rows_Factory::pane() leaves the key out when they are not
        $headers = $this->show_continues ? null : Rows_Json_Writer::HEADERS_PLACEHOLDER;
        $pane = $this->create_row_pane(Rows_Json_Writer::ROWS_PLACEHOLDER, $headers,
            Rows_Json_Writer::MIN_ROW_INDEX_PLACEHOLDER);

        return $this->make_folder_view($pane, MediaURL::decode(static::ID), $plugin_cookies);
    }

    /**
     * @return array
     */
    public function get_empty_rows_pane()
    {
        hd_debug_print(null, true);

        $message = $this->plugin->is_vod_playlist() ? TR::t('err_vod_playlist') : TR::t('err_empty_playlist');
        $defs[] = GComps_Factory::label_v2(GComp_Geom::place_center(), null, $message, 1, "#AFAFA0FF", 60);

        $rows[] = Rows_Factory::vgap_row(50);
        $rows[] = Rows_Factory::gcomps_row('single_row', $defs, null, 1920, 500);

        return Rows_Factory::pane($rows);
    }

    /**
     * @inheritDoc
     */
    public function get_rows_pane(MediaURL $media_url, $plugin_cookies)
    {
        hd_debug_print(null, true);

        if ($this->plugin->is_vod_playlist()) {
            return $this->get_empty_rows_pane();
        }

        if (!$this->plugin->get_sql_playlist()) {
            return $this->get_empty_rows_pane();
        }

        $search_text = safe_get_value($media_url, self::SEARCH_TEXT);
        if ($search_text !== null) {
            return $this->get_search_rows_pane($search_text);
        }

        $collector = new Rows_Array_Collector();
        if (!$this->produce_rows($collector)) {
            hd_debug_print('no category rows');
            return $this->get_empty_rows_pane();
        }

        return $this->create_row_pane($collector->get_rows(), $collector->get_headers(),
            $this->min_row_index_for_y2());
    }

    /**
     * Runs the search typed into the search dialog and opens its result as a
     * folder of its own, one row of the channels found.
     *
     * Searches do not nest: a search started from a search folder closes it
     * and opens the new result in its place.
     *
     * @param string $search_text
     * @param bool $from_search_folder
     * @return array|null
     */
    protected function do_search($search_text, $from_search_folder)
    {
        $search_text = trim($search_text);
        if ($search_text === '') {
            return null;
        }

        $this->plugin->set_parameter(PARAM_LAST_TV_SEARCH, $search_text);

        $found = $this->plugin->search_channels($search_text, $this->plugin->get_bool_setting(PARAM_NEWUI_SEARCH_BY_GROUPS));
        if (empty($found)) {
            return $this->plugin->show_search_not_found($this);
        }

        $this->search_results = array($search_text => $found);

        $open_action = Action_Factory::open_folder(self::make_search_media_url_str($search_text),
            TR::t('search__1', $search_text));

        return $from_search_folder ? Action_Factory::close_and_run($open_action) : $open_action;
    }

    /**
     * The pane of a search folder: one row of the channels whose name contains
     * $search_text. Each channel keeps the group it was found in, so playing,
     * favorites and the channel menu behave as they do in that group's row.
     *
     * @param string $search_text
     * @return array
     */
    protected function get_search_rows_pane($search_text)
    {
        hd_debug_print(null, true);

        $this->update_new_ui_settings();

        if (isset($this->search_results[$search_text])) {
            $found = $this->search_results[$search_text];
        } else {
            $found = $this->plugin->search_channels($search_text, $this->plugin->get_bool_setting(PARAM_NEWUI_SEARCH_BY_GROUPS));
        }
        $this->search_results = null;

        if (empty($found)) {
            $defs[] = GComps_Factory::label_v2(GComp_Geom::place_center(), null,
                TR::t('tv_screen_not_found'), 1, "#AFAFA0FF", 60);

            $rows[] = Rows_Factory::vgap_row(50);
            $rows[] = Rows_Factory::gcomps_row('single_row', $defs, null, 1920, 500);

            return Rows_Factory::pane($rows);
        }

        $fav_map = array_flip($this->plugin->get_channels_order($this->plugin->get_fav_id()));
        $fav_stickers = $this->get_fav_stickers();

        // one row for the whole result, or one per group the channels were
        // found in; search_channels() returns them in group order already
        $split = $this->plugin->get_bool_setting(PARAM_NEWUI_SEARCH_BY_GROUPS);
        $groups = array();
        foreach ($found as $channel_row) {
            $channel_id = $channel_row[COLUMN_CHANNEL_ID];
            $group_id = $channel_row[COLUMN_GROUP_ID];
            $groups[$split ? $group_id : ''][] = Rows_Factory::add_regular_item(
                PARAM_GROUP_ID . ':' . self::row_id_escape($group_id) . ';' . PARAM_CHANNEL_ID . ':' . self::row_id_escape($channel_id),
                $this->plugin->get_channel_picon($channel_row, false),
                $channel_row[COLUMN_SHOW_TITLE],
                isset($fav_map[$channel_id]) ? $fav_stickers : null
            );
        }

        // the search rows are always clusters with a header, whatever the
        // layout of the main pane: the header is what the icons line up with
        $this->show_continues = false;

        $show_count = $this->plugin->get_bool_setting(PARAM_NEWUI_SHOW_CHANNEL_COUNT, false);
        $action = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER);
        $rows = array();
        $headers = array();
        $regular_row = null;
        $row_ndx = 0;
        foreach ($groups as $group_id => $items) {
            $text = str_replace('|', '¦', $split ? (string)$group_id : $search_text);
            if ($show_count) {
                $text .= ' (' . count($items) . ')';
            }
            $title = $split ? $text : TR::t('search__1', $text);

            $row_id = self::SEARCH_GROUP_ID . $row_ndx++;
            $collector = new Rows_Array_Collector();
            $this->emit_group_rows($collector, $items, $row_id, $title, $title, $action,
                $split ? null : TitleRowsParams::fav_caption_color);
            $group_rows = $collector->get_rows();

            unset($group_rows[0][PluginRow::options]);
            $gap_row = Rows_Factory::vgap_row(1, 100);
            $gap_row[PluginRow::options] = PLUGIN_ROW_OPT_FIRST_IN_CLUSTER;
            $gap_row[PluginRow::header_id] = $row_id;
            $gap_row[PluginRow::id] = 'vgap:' . $row_id;
            $rows[] = $gap_row;
            foreach ($group_rows as $row) {
                $rows[] = $row;
            }
            $rows[] = Rows_Factory::vgap_row(1, 20);

            foreach ($collector->get_headers() as $header) {
                $headers[] = $header;
            }

            if ($regular_row === null) {
                $regular_row = $group_rows[1];
            }
        }
        $rows[] = Rows_Factory::vgap_row(79, 60);

        hd_debug_print('added search result: ' . count($found) . ' channels in ' . count($groups) . ' rows', true);

        $pane = $this->create_row_pane($rows, $headers, 0);
        $template = &$pane[PluginRowsPane::regular_item_params_templates]['common'];
        $template[PluginRegularItemParams::def][PluginRegularItemVariableParams::height] = $regular_row[PluginRow::height];
        $template[PluginRegularItemParams::sel][PluginRegularItemVariableParams::height] = $regular_row[PluginRow::height];
        $template[PluginRegularItemParams::inactive][PluginRegularItemVariableParams::height] = $regular_row[PluginRow::inactive_height];
        unset($template);

        $pane[PluginRowsPane::screen_y2] = 600;
        // older firmware has no header params
        if (defined('PluginRowsPane::header_font_size')) {
            $pane[PluginRowsPane::header_font_size] = 33;
            $pane[PluginRowsPane::header_min_font_size] = 20;
            $pane[PluginRowsPane::max_header_width] = 410;
            $pane[PluginRowsPane::min_header_width] = 410;
        }

        return $pane;
    }

    /**
     * Invalidates the NewUI folder after a channel changed, and the search
     * folder too when the change was made from one: it is a folder of its own
     * and would keep showing the channel as it was.
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    protected function invalidate_rows_folders($user_input, $plugin_cookies)
    {
        $post_action = null;
        if (self::is_search_folder($user_input)) {
            $post_action = Action_Factory::invalidate_folders(array($user_input->parent_media_url));
        }

        return Action_Factory::invalidate_epfs_folders($plugin_cookies, $post_action);
    }

    /**
     * Whether $group_id is the id of a search row: a search folder has one
     * row, or one per group, with ids SEARCH_GROUP_ID followed by the row index.
     *
     * @param string|null $group_id
     * @return bool
     */
    protected static function is_search_group_id($group_id)
    {
        return is_string($group_id) && strncmp($group_id, self::SEARCH_GROUP_ID, strlen(self::SEARCH_GROUP_ID)) === 0;
    }

    /**
     * A row of a category of the playlist (all channels included): not the favorites, the history, the changed
     * channels or a search result
     *
     * @param string|null $group_id
     * @param string $fav_id the favorites group of the playlist
     * @return bool
     */
    protected static function is_regular_group_id($group_id, $fav_id)
    {
        return is_string($group_id) && $group_id !== '' && $group_id !== $fav_id
            && $group_id !== TV_FAV_GROUP_ID && $group_id !== TV_FAV_COMMON_GROUP_ID
            && $group_id !== TV_HISTORY_GROUP_ID && $group_id !== TV_CHANGED_CHANNELS_GROUP_ID
            && !self::is_search_group_id($group_id);
    }

    /**
     * Whether $user_input came from a search folder rather than the NewUI one.
     *
     * @param object $user_input
     * @return bool
     */
    protected static function is_search_folder($user_input)
    {
        $parent_url = safe_get_value($user_input, 'parent_media_url');

        return !empty($parent_url) && isset(MediaURL::decode($parent_url)->{self::SEARCH_TEXT});
    }

    /**
     * Produces every row of the pane into $sink, in the order they are drawn.
     *
     * $sink is either a Rows_Array_Collector, when the rows become a pane
     * handed back to the framework, or a Rows_Json_Writer, when they go
     * straight into the epfs file. Having one implementation for both is what
     * lets the streamed file and the in-memory pane stay identical.
     *
     * Rows only make a pane at all if the regular category rows produced
     * something: a playlist with nothing but history and favorites has always
     * rendered as the empty pane, and that is kept here.
     *
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @return bool false when the caller should fall back to get_empty_rows_pane()
     */
    public function produce_rows($sink)
    {
        hd_debug_print(null, true);

        $this->has_history_rows = false;

        $specials = $this->plugin->get_groups(PARAM_GROUP_SPECIAL, PARAM_ALL, COLUMN_GROUP_ID);
        $specials = array_flip(is_array($specials) ? $specials : array());

        // the order below is the order these rows appear on screen, which is
        // what the array_merge() of the per-source row arrays used to decide
        if (isset($specials[TV_HISTORY_GROUP_ID])) {
            $this->get_history_rows($sink);
        }

        if (isset($specials[TV_FAV_GROUP_ID])) {
            $this->get_favorites_rows($sink);
        }

        if (isset($specials[TV_CHANGED_CHANNELS_GROUP_ID])) {
            $this->get_changed_channels_rows($sink);
        }

        if (isset($specials[TV_ALL_CHANNELS_GROUP_ID])) {
            $this->get_all_channels_row($sink);
        }

        $produced = $this->get_regular_rows($sink);

        // a streaming sink has already written the head of the file, so this
        // reaches the pane through the tail instead
        $sink->set_deferred_value(Rows_Json_Writer::MIN_ROW_INDEX_PLACEHOLDER, $this->min_row_index_for_y2());

        return $produced;
    }

    /**
     * The first row index the shorter part of the screen applies from. A
     * history row is drawn above everything else and pushes it down by one.
     *
     * @return int
     */
    protected function min_row_index_for_y2()
    {
        return $this->has_history_rows ? 2 : 1;
    }

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// Protected methods

    /**
     * @param array|string $rows # rows, or the writer placeholder when streaming
     * @param array|string|null $headers
     * @param int|string $min_row_index_for_y2 # 2 when a history row is drawn
     *                   first, 1 otherwise - or the writer placeholder, since
     *                   which it is only becomes known once the rows are built
     * @return array
     */
    protected function create_row_pane($rows, $headers, $min_row_index_for_y2)
    {
        $pane = Rows_Factory::pane(
            $rows,
            $headers,
            Rows_Factory::focus(GCOMP_FOCUS_DEFAULT_CUT_IMAGE, GCOMP_FOCUS_DEFAULT_RECT),
            null,
            true,
            true,
            -1,
            null,
            null,
            RowsParams::hfactor,
            RowsParams::vfactor,
            $this->GetRowsItemsParams('vgravity'),
            RowsParams::vend_min_offset
        );

        Rows_Factory::pane_set_geometry(
            $pane,
            PaneParams::width,
            PaneParams::height,
            PaneParams::dx,
            PaneParams::dy,
            PaneParams::info_height,
            $min_row_index_for_y2,
            PaneParams::width - PaneParams::info_dx,
            PaneParams::info_height - PaneParams::info_dy,
            PaneParams::info_dx,
            PaneParams::info_dy,
            PaneParams::vod_width,
            PaneParams::vod_height
        );

        $rowItemsParams = $this->GetRowsItemsParamsClass();
        $icon_prop = $this->GetRowsItemsParams(self::ICON_PROP);
        $width = (int)(RowsParams::width / $rowItemsParams::items_in_row);

        $def_params = Rows_Factory::variable_params(
            $width,
            $width,
            $rowItemsParams::def_icon_dx,
            $rowItemsParams::icon_width,
            $rowItemsParams::icon_width * $icon_prop,
            $rowItemsParams::def_icon_dy,
            $rowItemsParams::def_caption_dy,
            $rowItemsParams::def_caption_color,
            $rowItemsParams::caption_font_size
        );

        $sel_icon_width = $rowItemsParams::icon_width + $rowItemsParams::sel_zoom_delta;
        $sel_params = Rows_Factory::variable_params(
            $width,
            $width,
            $rowItemsParams::sel_icon_dx,
            $sel_icon_width,
            $sel_icon_width * $icon_prop,
            $rowItemsParams::sel_icon_dy,
            $rowItemsParams::sel_caption_dy,
            $rowItemsParams::sel_caption_color,
            $rowItemsParams::caption_font_size
        );

        $width_inactive = (int)(RowsParams::inactive_width / $rowItemsParams::items_in_row);
        $inactive_icon_width = $rowItemsParams::icon_width_inactive;
        $inactive_params = Rows_Factory::variable_params(
            $width_inactive,
            $width_inactive * $icon_prop,
            $rowItemsParams::inactive_icon_dx,
            $inactive_icon_width,
            $inactive_icon_width * $icon_prop,
            $rowItemsParams::inactive_icon_dy,
            $rowItemsParams::inactive_caption_dy,
            $rowItemsParams::inactive_caption_color,
            $rowItemsParams::caption_font_size
        );

        $params = Rows_Factory::item_params(
            $def_params,
            $sel_params,
            $inactive_params,
            get_image_path($this->GetRowsItemsParams(self::ICON_LOADING)),
            get_image_path($this->GetRowsItemsParams(self::ICON_FAILED)),
            $rowItemsParams::caption_max_num_lines,
            $rowItemsParams::caption_line_spacing,
            Rows_Factory::margins(6, 2, 2, 2)
        );

        Rows_Factory::set_item_params_template($pane, 'common', $params);

        return $pane;
    }

    /**
     * Builds the streamer that turns one group's items into rows.
     *
     * Everything it needs except the items is constant for the whole group, so
     * it is worked out once here rather than per row - a group of 7000
     * channels is 1000 rows.
     *
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @param string $row_id
     * @param string $title # row title, carries the channel count when enabled
     * @param string $caption # group caption, shown on the title row
     * @param array|null $action
     * @param string|null $color
     * @return Rows_Group_Streamer
     */
    protected function make_group_streamer($sink, $row_id, $title = '', $caption = '', $action = null, $color = null)
    {
        $options = null;
        $header_id = null;
        $header = null;
        if (!$this->show_continues) {
            $options = PLUGIN_ROW_OPT_FIRST_IN_CLUSTER;
            $header_id = $row_id;
            $headers = array();
            Rows_Factory::add_header($headers, $header_id, $caption, true);
            $header = $headers[0];
        }

        $group_id = self::row_id_encoder(array(PARAM_GROUP_ID => $row_id));
        $title_id = self::row_id_encoder(array('title_id' => $row_id));
        $title_row = Rows_Factory::title_row($title_id, $caption, $group_id, $color, $options);

        $rowItemsParams = $this->GetRowsItemsParamsClass();
        $icon_prop = $this->GetRowsItemsParams(self::ICON_PROP);
        $height = (int)(RowsParams::width * $icon_prop / $rowItemsParams::items_in_row);
        $inactive_height = (int)(RowsParams::inactive_width * $icon_prop / $rowItemsParams::items_in_row);

        $template = Rows_Factory::regular_row_template(
            'common', $title, $group_id, $header_id, $action, $height, $inactive_height);

        return new Rows_Group_Streamer($sink, $rowItemsParams::items_in_row,
            $title_row, $header, $group_id . ';row_idx:', $template);
    }

    /**
     * Emits one group built from an already collected item list. For the rows
     * that are small by nature - history, favorites, changed channels. The two
     * rows that scale with the playlist feed a streamer directly instead.
     *
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @param array $items
     * @param string $row_id
     * @param string $title
     * @param string $caption
     * @param array|null $action
     * @param string|null $color
     * @return bool whether the group produced any rows
     */
    protected function emit_group_rows($sink, $items, $row_id, $title = '', $caption = '', $action = null, $color = null)
    {
        if (empty($items)) {
            return false;
        }

        $streamer = $this->make_group_streamer($sink, $row_id, $title, $caption, $action, $color);
        foreach ($items as $item) {
            $streamer->add_item($item);
        }

        return $streamer->flush();
    }

    /**
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @return void
     */
    protected function get_history_rows($sink)
    {
        hd_debug_print(null, true);
        if ($this->clear_playback_points) {
            $this->clear_playback_points = false;
            return;
        }

        if (!$this->plugin->get_bool_setting(PARAM_SHOW_HISTORY)) {
            return;
        }

        // without the playlist channels get_channel_info() fails for every history entry
        if (!$this->plugin->is_playlist_channels_loaded()) {
            return;
        }

        // Fill view history data
        $now = time();
        $watched = array();
        foreach ($this->plugin->get_tv_history() as $channel_row) {
            $channel_id = $channel_row[COLUMN_CHANNEL_ID];
            $channel_ts = $channel_row[COLUMN_TIMESTAMP];
            $start_tm = $channel_row[COLUMN_TIME_START];
            $end_tm = $channel_row[COLUMN_TIME_END];
            $epg_len = $end_tm - $start_tm;
            $progress = 0;
            $channel_info = $this->plugin->get_channel_info($channel_id);
            if (empty($channel_info)) continue;

            $title = self::channel_caption($channel_info);
            // program epg available
            if ($channel_ts > 0) {
                $title = format_datetime('d.m H:i', $channel_ts);
                if ($start_tm === 0 || $end_tm === 0) {
                    $prog_info = $this->plugin->get_epg_info($channel_id, $channel_ts);
                    $start_tm = $prog_info[PluginTvEpgProgram::start_tm_sec];
                    $epg_len = $prog_info[PluginTvEpgProgram::end_tm_sec] - $start_tm;
                }

                if ($channel_ts >= $now - $channel_info[COLUMN_ARCHIVE] * 86400 - 60 && $epg_len !== 0) {
                    $progress = max(0.01, min(1.0, round(($channel_ts - $start_tm) / $epg_len, 2)));
                }
            }

            $watched[(string)$channel_id] = array(
                PARAM_CHANNEL_ID => $channel_id,
                PARAM_ARCHIVE_TM => $channel_ts,
                PARAM_VIEW_PROGRESS => $progress,
                PARAM_PROGRAM_TITLE => $title,
                // keep the row we already queried, the item loop below needs it
                PARAM_CHANNEL_ROW => $channel_info,
            );
        }

        // fill view history row items
        $rowItemsParams = $this->GetRowsItemsParamsClass();
        $icon_prop = $this->GetRowsItemsParams(self::ICON_PROP);
        $sticker_y = $rowItemsParams::icon_width * $icon_prop - $rowItemsParams::view_progress_height;
        $item_id_prefix = PARAM_GROUP_ID . ':' . TV_HISTORY_GROUP_ID . ';' . PARAM_CHANNEL_ID . ':';
        $items = array();
        foreach ($watched as $item) {
            $channel_id = $item[COLUMN_CHANNEL_ID];
            $channel_row = $item[PARAM_CHANNEL_ROW];

            $stickers = null;
            $icon = $this->plugin->get_channel_picon($channel_row, false);
            if ($item[COLUMN_VIEW_PROGRESS] > 0) {
                // item size 229x142
                if (!empty($item['program_icon_url'])) {
                    // add small channel logo
                    $rect = Rows_Factory::r(129, 0, 100, 64);
                    $stickers[] = Rows_Factory::add_regular_sticker_rect($rowItemsParams::fav_sticker_logo_bg_color, $rect);
                    $stickers[] = Rows_Factory::add_regular_sticker_image($icon, $rect);
                }

                // add progress indicator
                $stickers[] = Rows_Factory::add_regular_sticker_rect(
                    $rowItemsParams::view_total_color,
                    Rows_Factory::r(0, $sticker_y, $rowItemsParams::icon_width, $rowItemsParams::view_progress_height)
                ); // total

                $stickers[] = Rows_Factory::add_regular_sticker_rect(
                    $rowItemsParams::view_viewed_color,
                    Rows_Factory::r(0, $sticker_y, $rowItemsParams::icon_width * $item[COLUMN_VIEW_PROGRESS], $rowItemsParams::view_progress_height)
                ); // viewed
            }

            $items[] = Rows_Factory::add_regular_item(
                $item_id_prefix . self::row_id_escape($channel_id) . ';' . PARAM_ARCHIVE_TM . ':' . $item[COLUMN_ARCHIVE_TM],
                $icon, $item[COLUMN_PROGRAM_TITLE], $stickers);
        }

        $added = $this->emit_group_rows($sink, $items,
            TV_HISTORY_GROUP_ID,
            TR::t('tv_screen_continue'),
            TR::t('tv_screen_continue_view'),
            User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER),
            TitleRowsParams::history_caption_color
        );

        $this->has_history_rows = $added;

        if ($added) {
            hd_debug_print('added history: ' . count($items) . ' channels', true);
        }
    }

    /**
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @return void
     */
    protected function get_favorites_rows($sink)
    {
        hd_debug_print(null, true);
        if (!$this->plugin->get_bool_setting(PARAM_SHOW_FAVORITES)) {
            return;
        }

        // without the playlist channels get_channel_info() fails for every favorite
        if (!$this->plugin->is_playlist_channels_loaded()) {
            return;
        }

        $fav_id = $this->plugin->get_fav_id();
        $item_id_prefix = PARAM_GROUP_ID . ':' . self::row_id_escape($fav_id) . ';' . PARAM_CHANNEL_ID . ':';
        $items = array();
        foreach ($this->plugin->get_fav_ids_by_order($fav_id) as $id) {
            $channel_row = $this->plugin->get_channel_info($id, false);
            if (empty($channel_row)) continue;

            $items[] = Rows_Factory::add_regular_item(
                $item_id_prefix . self::row_id_escape($id),
                $this->plugin->get_channel_picon($channel_row, false),
                self::channel_caption($channel_row)
            );
        }

        $caption = $this->plugin->get_fav_caption();
        $added = $this->emit_group_rows($sink, $items,
            $fav_id,
            $caption,
            $caption,
            User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER),
            TitleRowsParams::fav_caption_color
        );

        if ($added) {
            hd_debug_print('added favorites: ' . count($items) . ' channels', true);
        }
    }

    /**
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @return void
     */
    protected function get_changed_channels_rows($sink)
    {
        hd_debug_print(null, true);

        if (!$this->plugin->get_bool_setting(PARAM_SHOW_CHANGED_CHANNELS) || !$this->plugin->get_changed_channels_count(PARAM_CHANGED)) {
            return;
        }

        $rowItemsParams = $this->GetRowsItemsParamsClass();
        $bg = Rows_Factory::add_regular_sticker_rect(
            $rowItemsParams::fav_sticker_bg_color,
            Rows_Factory::r(0, 0, $rowItemsParams::fav_sticker_bg_width, $rowItemsParams::fav_sticker_bg_width)
        );
        $added_stickers[] = $bg;

        $added_stickers[] = Rows_Factory::add_regular_sticker_image(
            get_image_path('add.png'),
            Rows_Factory::r(0, 2, $rowItemsParams::fav_sticker_icon_width, $rowItemsParams::fav_sticker_icon_height)
        );

        $removed_stickers[] = $bg;
        $removed_stickers[] = Rows_Factory::add_regular_sticker_image(
            get_image_path('del.png'),
            Rows_Factory::r(0, 2, $rowItemsParams::fav_sticker_icon_width, $rowItemsParams::fav_sticker_icon_height)
        );

        $items = array();
        $group_id = TV_CHANGED_CHANNELS_GROUP_ID;
        $item_id_prefix = PARAM_GROUP_ID . ':' . $group_id . ';' . PARAM_CHANNEL_ID . ':';
        foreach ($this->plugin->get_changed_channels(PARAM_NEW) as $channel_row) {
            if (empty($channel_row)) continue;

            $items[] = Rows_Factory::add_regular_item(
                $item_id_prefix . self::row_id_escape($channel_row[COLUMN_CHANNEL_ID]),
                $this->plugin->get_channel_picon($channel_row, false),
                $channel_row[COLUMN_TITLE],
                $added_stickers
            );
        }

        $removed_channels = $this->plugin->get_changed_channels(PARAM_REMOVED);
        // the constant is a bare file name ('unset.png'); it has to go through
        // get_image_path() to become a url the box can resolve, the same way
        // create_row_pane() wraps it for the item params template
        $failed_url = get_image_path($this->GetRowsItemsParams(self::ICON_FAILED));
        foreach ($removed_channels as $channel_row) {
            if (empty($channel_row)) continue;

            $items[] = Rows_Factory::add_regular_item(
                $item_id_prefix . self::row_id_escape($channel_row[COLUMN_CHANNEL_ID]),
                $failed_url,
                $channel_row[COLUMN_TITLE],
                $removed_stickers
            );
        }

        $added = $this->emit_group_rows($sink, $items,
            TV_CHANGED_CHANNELS_GROUP_ID,
            TR::t('plugin_changed'),
            TR::t('plugin_changed'),
            User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER),
            TitleRowsParams::fav_caption_color
        );

        if ($added) {
            hd_debug_print('added changed channels: ' . count($items) . ' channels', true);
        }
    }

    /**
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @return void
     */
    protected function get_all_channels_row($sink)
    {
        hd_debug_print(null, true);

        if (!$this->plugin->get_bool_setting(PARAM_SHOW_ALL)) {
            return;
        }

        // The title carries the channel count when that is switched on, and it
        // goes on every row of the group - so it has to be known before the
        // first row is emitted. Counting in the database is what lets the
        // channels themselves be streamed rather than collected.
        if ($this->plugin->get_bool_setting(PARAM_NEWUI_SHOW_CHANNEL_COUNT, false)) {
            $title = TR::t('plugin_all_channels__1',
                $this->plugin->get_channels_cnt(TV_ALL_CHANNELS_GROUP_ID, PARAM_ENABLED));
        } else {
            $title = TR::t('plugin_all_channels');
        }

        $streamer = $this->make_group_streamer($sink,
            TV_ALL_CHANNELS_GROUP_ID,
            $title,
            TR::t('plugin_all_channels'),
            User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER)
        );

        // icons_only: this row draws an icon and a caption, nothing here reads
        // the url/catchup/ext_params columns that pl.* would drag into PHP
        $cursor = $this->plugin->query_channels(TV_ALL_CHANNELS_GROUP_ID, PARAM_ENABLED);
        $count = $this->stream_channels($cursor, $streamer,
            PARAM_GROUP_ID . ':' . TV_ALL_CHANNELS_GROUP_ID . ';' . PARAM_CHANNEL_ID . ':',
            array_flip($this->plugin->get_channels_order($this->plugin->get_fav_id()))
        );

        if ($streamer->flush()) {
            hd_debug_print("added all channels: $count channels", true);
        }
    }

    /**
     * Walks a channel cursor, turning each row into a pane item for $streamer.
     *
     * This is the hottest loop in the whole pane, so it is written to make as
     * few PHP calls per channel as it can: the cursor is walked here rather
     * than handed to a callback, and Rows_Factory::add_regular_item() is built
     * inline. On the 5.3 target a saved call per channel is worth more than
     * the shared helper.
     *
     * @param SQLite3Result|false $cursor
     * @param Rows_Group_Streamer $streamer
     * @param string $item_id_prefix
     * @param array $fav_map # channel ids in favorites, as keys
     * @return int channels streamed
     */
    protected function stream_channels($cursor, $streamer, $item_id_prefix, $fav_map)
    {
        if ($cursor === false) {
            return 0;
        }

        $fav_stickers = $this->get_fav_stickers();
        $items_in_row = $streamer->get_items_in_row();
        $chunk = array();
        $in_row = 0;
        $count = 0;
        while ($channel_row = $cursor->fetchArray(SQLITE3_ASSOC)) {
            $channel_id = $channel_row[COLUMN_CHANNEL_ID];
            $item = array(
                PluginRegularItem::id => $item_id_prefix . strtr($channel_id, self::$id_escape),
                PluginRegularItem::icon_url => $this->plugin->get_channel_picon($channel_row, false),
            );
            // show_title, not title: the caption is the name the user gave the
            // channel. The query resolved the fallback, so there is no branch
            // for it here; COLUMN_TITLE is still what the picon matched on.
            if (isset($channel_row[COLUMN_SHOW_TITLE])) {
                $item[PluginRegularItem::caption] = $channel_row[COLUMN_SHOW_TITLE];
            }
            if (isset($fav_map[$channel_id])) {
                $item[PluginRegularItem::stickers] = $fav_stickers;
            }

            $chunk[] = $item;
            $count++;
            if (++$in_row === $items_in_row) {
                $streamer->put_chunk($chunk);
                $chunk = array();
                $in_row = 0;
            }
        }

        if ($in_row !== 0) {
            $streamer->put_chunk($chunk);
        }

        return $count;
    }

    /**
     * @param Rows_Array_Collector|Rows_Json_Writer $sink
     * @return bool whether any category row was produced
     */
    protected function get_regular_rows($sink)
    {
        hd_debug_print(null, true);

        $action_enter = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_ENTER);

        $fav_id = $this->plugin->get_fav_id();
        // flipped once: in_array() over the favorites list per channel is
        // O(channels * favorites) and dominates the build on big playlists
        $fav_group = array_flip($this->plugin->get_channels_order($fav_id));
        $show_adult = $this->plugin->get_bool_setting(PARAM_SHOW_ADULT);
        $groups = $this->plugin->get_groups_by_order($show_adult);
        $show_count = $this->plugin->get_bool_setting(PARAM_NEWUI_SHOW_CHANNEL_COUNT, false);

        $added = false;
        $total = 0;
        foreach ($groups as $group_row) {
            $group_id = $group_row[COLUMN_GROUP_ID];

            // the count goes on every row of the group, so it has to be known
            // before the first one is emitted - counted in the database rather
            // than by collecting the group's channels first
            // the caption of the cluster is the title too: a renamed group keeps its id
            $caption = str_replace('|', '¦', $group_row[COLUMN_TITLE]);
            $title = $caption;
            if ($show_count) {
                $title .= " (" . $this->plugin->get_channels_by_order_cnt($group_id, $show_adult) . ")";
            }

            $streamer = $this->make_group_streamer($sink, $group_id, $title, $caption, $action_enter);

            // icons_only: only the caption and the picon columns are read here
            $cursor = $this->plugin->query_channels_by_order($group_id, $show_adult);
            $count = $this->stream_channels($cursor, $streamer,
                PARAM_GROUP_ID . ':' . self::row_id_escape($group_id) . ';' . PARAM_CHANNEL_ID . ':', $fav_group);

            if ($streamer->flush()) {
                $added = true;
                $total += $count;
            }
        }

        if ($added) {
            hd_debug_print("added group channels: $total channels", true);
            return true;
        }

        return false;
    }

    /**
     * The caption to draw for a channel: the name the user gave it, falling
     * back to the playlist name when they have not renamed it.
     *
     * The classic screens have always read show_title this way. These rows
     * read the raw playlist title, so a renamed channel kept its old name in
     * the NewUI only. For rows built from a cursor the query resolves this
     * instead ({@see Dune_Default_Sqlite_Engine::ICON_ITEM_COLUMNS}); this is
     * for the rows built from whole channel_info rows.
     *
     * @param array $channel_row
     * @return string|null
     */
    protected static function channel_caption($channel_row)
    {
        if (isset($channel_row[COLUMN_SHOW_TITLE]) && $channel_row[COLUMN_SHOW_TITLE] !== '') {
            return $channel_row[COLUMN_SHOW_TITLE];
        }

        return safe_get_value($channel_row, COLUMN_TITLE);
    }

    /**
     * @return array
     */
    protected function get_fav_stickers()
    {
        if ($this->fav_stickers !== null) {
            return $this->fav_stickers;
        }

        $rowItemsParams = $this->GetRowsItemsParamsClass();
        $fav_stickers[] = Rows_Factory::add_regular_sticker_rect(
            $rowItemsParams::fav_sticker_bg_color,
            Rows_Factory::r(
                $rowItemsParams::icon_width - $rowItemsParams::fav_sticker_bg_width,
                0,
                $rowItemsParams::fav_sticker_bg_width,
                $rowItemsParams::fav_sticker_bg_width
            )
        );

        $fav_stickers[] = Rows_Factory::add_regular_sticker_image(
            get_image_path($rowItemsParams::fav_sticker_icon_url),
            Rows_Factory::r(
                $rowItemsParams::icon_width - ($rowItemsParams::fav_sticker_bg_width + $rowItemsParams::fav_sticker_fav_icon_size) / 2,
                ($rowItemsParams::fav_sticker_bg_height - $rowItemsParams::fav_sticker_fav_icon_size) / 2,
                $rowItemsParams::fav_sticker_fav_icon_size,
                $rowItemsParams::fav_sticker_fav_icon_size
            )
        );

        $this->fav_stickers = $fav_stickers;

        return $fav_stickers;
    }

    /**
     * @param MediaURL $media_url
     * @return array|null
     */
    protected function do_get_info_children($media_url)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        $fav_id = $this->plugin->get_fav_id();
        $group_id = safe_get_value($media_url, COLUMN_GROUP_ID);
        $channel_id = safe_get_value($media_url, COLUMN_CHANNEL_ID);
        $archive_tm = safe_get_value($media_url, PARAM_ARCHIVE_TM, -1);

        if (is_null($channel_id) || empty($group_id)) {
            return null;
        }

        // rows of the epfs cache stay on screen after a failed playlist load, the channels table is gone then
        if (!$this->plugin->is_playlist_channels_loaded()) {
            return null;
        }

        $channel_row = $this->plugin->get_channel_info($channel_id);
        if (empty($channel_row)) {
            hd_debug_print("Unknown channel $channel_id");
            return null;
        }

        $title_num = 1;
        $defs = array();

        ///////////// Channel number /////////////////

        $pos = PaneParams::$ch_num_pos[$this->plugin->get_setting(PARAM_NEWUI_CHANNEL_POSITION, 0)];
        $defs[] = GComps_Factory::label(
            GComp_Geom::place_top_left(130, 50, $pos['x'], $pos['y']),
            null,
            $channel_row[COLUMN_CH_NUMBER],
            1,
            PaneParams::ch_num_font_color,
            PaneParams::ch_num_font_size,
            'ch_number'
        );

        ///////////// Channel title /////////////////

        $defs[] = GComps_Factory::label(
            GComp_Geom::place_top_left(PaneParams::info_width, PaneParams::prog_item_height),
            null,
            self::channel_caption($channel_row),
            1,
            PaneParams::ch_title_font_color,
            PaneParams::ch_title_font_size,
            'ch_title'
        );
        $next_pos_y = PaneParams::prog_item_height;

        ///////////// start_time, end_time, genre, country, person /////////////////

        $epg_data = $this->plugin->get_epg_info($channel_id, $archive_tm);
        $desc = safe_get_value($epg_data, PluginTvEpgProgram::description);
        if (!isset($epg_data[PluginTvEpgProgram::start_tm_sec])) {
            hd_debug_print('no epg data');
            if (!empty($desc)) {
                $geom = GComp_Geom::place_top_left(PaneParams::info_width, -1, 0, $next_pos_y);
                $defs[] = GComps_Factory::label($geom,
                    null,
                    $desc,
                    13 - $title_num,
                    PaneParams::prog_item_font_color,
                    PaneParams::prog_item_font_size,
                    'ch_desc',
                    array('line_spacing' => 6)
                );
            }
        } else {
            $program = (object)array();
            $program->time = sprintf('%s - %s',
                format_datetime('H:i', safe_get_value($epg_data, PluginTvEpgProgram::start_tm_sec)),
                format_datetime('H:i', safe_get_value($epg_data, PluginTvEpgProgram::end_tm_sec))
            );

            $sub_title = safe_get_value($epg_data, PluginTvExtEpgProgram::sub_title);
            if (!empty($sub_title)) {
                $geom = GComp_Geom::place_top_left(PaneParams::info_width, -1, 0, $next_pos_y);
                $defs[] = GComps_Factory::label($geom,
                    null,
                    $sub_title,
                    1,
                    PaneParams::prog_title_font_color,
                    PaneParams::prog_item_font_size,
                    'prog_sub_title');
                $next_pos_y += PaneParams::prog_item_height;
            }

            if (isset($epg_data[PluginTvEpgProgram::icon_url])) {
                $fanart_url = $epg_data[PluginTvEpgProgram::icon_url];
            }

            // duration
            $geom = GComp_Geom::place_top_left(PaneParams::info_width, PaneParams::prog_item_height, 0, $next_pos_y);
            $defs[] = GComps_Factory::label($geom,
                null,
                $program->time,
                1,
                PaneParams::prog_item_font_color,
                PaneParams::prog_item_font_size
            );
            $next_pos_y += PaneParams::prog_item_height;

            ///////////// Program title ////////////////

            $title = safe_get_value($epg_data, PluginTvEpgProgram::name);
            if (!empty($title)) {
                // utf-8 wrap: titles may hold chars outside cp1251 ('┊', emoji), iconv to cp1251 fails on them
                $lines = array_slice(wrap_string_to_array(preg_replace('/([!?])\.+\s*$/', '$1', $title), 40), 0, 2);

                $prog_title = implode("\n", $lines);

                if (strlen($prog_title) < strlen($title)) {
                    $prog_title = $title;
                }

                $lines = min(2, count($lines));
                $geom = GComp_Geom::place_top_left(PaneParams::info_width, PaneParams::prog_item_height, 0, $next_pos_y + ($lines > 1 ? 20 : 0));
                $defs[] = GComps_Factory::label($geom,
                    null,
                    $prog_title,
                    2,
                    PaneParams::prog_title_font_color,
                    PaneParams::prog_title_font_size,
                    'prog_title',
                    array('line_spacing' => 5)
                );
                $next_pos_y += (PaneParams::prog_item_height - 20) * $lines + ($lines > 1 ? 10 : 0);
                $title_num += $lines > 1 ? 1 : 0;
            } else {
                $title_num--;
            }

            ///////////// Description ////////////////

            if (!empty($desc)) {
                $geom = GComp_Geom::place_top_left(PaneParams::info_width, -1, 0, $next_pos_y + 5);
                $defs[] = GComps_Factory::label($geom,
                    null,
                    $desc,
                    10 - $title_num,
                    PaneParams::prog_item_font_color,
                    PaneParams::prog_item_font_size,
                    'prog_desc',
                    array('line_spacing' => 5)
                );
            }
        }

        // separator line
        $defs[] = GComps_Factory::get_rect_def(
            GComp_Geom::place_top_left(510, 4, 0, 590),
            null,
            PaneParams::separator_line_color
        );

        $dy_icon = 530;
        $dx = 0;
        hd_debug_print("newUI: $group_id");
        $in_fav = $this->plugin->is_channel_in_order($fav_id, $channel_id);
        // the keys with icons instead of captions: the red key switches the mode of moving in favorites, the
        // green and yellow ones move by one place or to the edge (a key that cannot move the channel is dimmed),
        // the blue one adds to favorites or removes from them (removes from the changed channels row there)
        $hints = array();
        if ($group_id === $fav_id) {
            $order = $this->plugin->get_channels_order($group_id);
            $is_first_channel = ($channel_id === reset($order));
            $is_last_channel = ($channel_id === end($order));
            $hints[] = array(PaneParams::fav_button_red, 'move.png', null, false);
            $hints[] = array(PaneParams::fav_button_green,
                $this->toggle_move ? 'arrow_begin_btn.png' : 'arrow_left_btn.png',
                $this->toggle_move ? 'arrow_left_btn.png' : 'arrow_begin_btn.png',
                $is_first_channel);
            $hints[] = array(PaneParams::fav_button_yellow,
                $this->toggle_move ? 'arrow_end_btn.png' : 'arrow_right_btn.png',
                $this->toggle_move ? 'arrow_right_btn.png' : 'arrow_end_btn.png',
                $is_last_channel);
        } else if (self::is_regular_group_id($group_id, $fav_id)) {
            $hints[] = array(PaneParams::fav_button_yellow, 'search.png', null, false);
        }
        if ($group_id === TV_CHANGED_CHANNELS_GROUP_ID) {
            // the blue key removes the channel from the changed channels row
            $hints[] = array(PaneParams::fav_button_blue, 'remove.png', null, false);
        } else {
            $hints[] = array(PaneParams::fav_button_blue,
                $in_fav ? 'fav_on.png' : 'fav_off.png',
                $in_fav ? 'fav_off.png' : 'fav_on.png',
                false);
        }

        // every key with its icon on a plate as the buttons of the movie card. The key image has a transparent
        // border of HINT_KEY_BORDER: it starts at the edge of the plate, the key itself after the padding
        $icon_dy = $dy_icon + (PaneParams::fav_btn_height - self::HINT_ICON_SIZE) / 2;
        $icon_dx = PaneParams::fav_btn_width - self::HINT_KEY_BORDER + self::HINT_KEY_GAP;
        $plate_w = $icon_dx + self::HINT_ICON_SIZE + self::HINT_KEY_BORDER;
        foreach ($hints as $hint) {
            list($key, $icon, $other_icon, $disabled) = $hint;
            Vod_Series_Card_View::add_plate($defs, $dx, $dy_icon, $plate_w, PaneParams::fav_btn_height,
                Vod_Series_Card_View::BTN_RADIUS, 'hint');
            if ($other_icon !== null) {
                // after the shell rereads the epfs files it loads only the images of the info shown right after
                // a move of the focus (device, r25): the icon of the other state is sent too, invisible, so that
                // the info of the next state finds it loaded
                $defs[] = GComps_Factory::get_image_def(
                    GComp_Geom::place_top_left(self::HINT_ICON_SIZE, self::HINT_ICON_SIZE, $dx + $icon_dx, $icon_dy),
                    null, get_image_path($other_icon), false, true, null, null, null, 0);
            }

            $alpha = $disabled ? 99 : 255;
            $defs[] = GComps_Factory::get_image_def(
                GComp_Geom::place_top_left(PaneParams::fav_btn_width, PaneParams::fav_btn_height, $dx, $dy_icon),
                null, $key, false, true, null, null, null, $alpha);

            $defs[] = GComps_Factory::get_image_def(
                GComp_Geom::place_top_left(self::HINT_ICON_SIZE, self::HINT_ICON_SIZE, $dx + $icon_dx, $icon_dy),
                null, get_image_path($icon), false, true, null, null, null, $alpha);
            $dx += $plate_w + self::HINT_GAP;
        }

        ///////////// Enclosing panel ////////////////

        $pane_def = GComps_Factory::get_panel_def('info_pane',
            GComp_Geom::place_top_left(PaneParams::pane_width, PaneParams::pane_height),
            null,
            $defs,
            GCOMP_OPT_PREPAINT
        );
        GComps_Factory::add_extra_var($pane_def, 'info_inf_dimmed', null, array('alpha' => 64));

        return array(
            'defs' => array($pane_def),
            'fanart_url' => empty($fanart_url) ? '' : $fanart_url,
            'adult' => $channel_row[COLUMN_ADULT] || $this->plugin->get_group_adult($channel_row[COLUMN_GROUP_ID]),
        );
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function create_popup_menu($user_input)
    {
        hd_debug_print(null, true);

        if (isset($user_input->selected_item_id)) {
            $media_url = self::row_id_decoder($user_input->selected_item_id);
        } else if (isset($user_input->selected_row_id)) {
            $media_url = self::row_id_decoder($user_input->selected_row_id);
        } else if (isset($user_input->item_id)) {
            $media_url = self::row_id_decoder($user_input->item_id);
        } else {
            $media_url = MediaURL::decode();
        }
        hd_debug_print($media_url, true);
        $fav_id = $this->plugin->get_fav_id();

        // show changing playlist and xmltv source in any place
        $menu_items = array();
        if (isset($user_input->{ACTION_EPG_CACHE_ENGINE})) {
            // case for menu item called from epg engine popup
            $this->plugin->epg_engine_menu_items($this, $menu_items);
        } else if (isset($user_input->selected_item_id)) {
            // popup menu for the selected channel in a row: the other actions first, then the colour keys of the key
            // hints in the key order with their icons (see Control_Factory::compose_popup_menu())
            hd_debug_print('in channels rows', true);
            $group_id = $media_url->{PARAM_GROUP_ID};
            $channel_id = $media_url->{PARAM_CHANNEL_ID};
            $is_fav_row = $group_id === $fav_id;
            $is_changed_row = $group_id === TV_CHANGED_CHANNELS_GROUP_ID;
            // the yellow key searches in a row of a regular category and moves the channel in the favorites
            $is_yellow_search = self::is_regular_group_id($group_id, $fav_id);

            $other_items = array();
            if ($group_id === TV_HISTORY_GROUP_ID) {
                hd_debug_print('in history rows', true);
                $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    ACTION_ITEM_REMOVE, TR::t('delete'), 'remove.png');
            } else {
                hd_debug_print("Selected channel in row: $channel_id", true);
                // a removed channel of the changed channels row is not in the playlist: nothing to hide or edit.
                // The channel list of a group can be edited for an ordinary group only, not for the special rows
                $is_removed = $is_changed_row
                    && $this->plugin->get_changed_channels_count(PARAM_REMOVED, $channel_id);
                $is_ordinary = !$is_changed_row && !$is_fav_row && $this->plugin->get_group($group_id, PARAM_GROUP_ORDINARY) !== null;

                // CLEAR clears the changed channels row, the blue key removes the channel from it: no hiding there.
                // A favorite channel is not hidden or its list edited from the favorites row
                if (!$is_changed_row && !$is_fav_row) {
                    $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                        ACTION_ITEM_DELETE, TR::t('tv_screen_hide_channel'), 'remove.png');

                    $other_items[] = Control_Factory::menu_separator();
                }

                if ($is_ordinary) {
                    $other_items[] = User_Input_Handler_Registry::create_popup_item_ext(
                        $this->plugin->do_edit_list_screen(static::ID,
                            Starnet_Edit_Channel_List_Screen::PARAM_EDIT_CHANNELS, $group_id,
                            array(PARAM_END_ACTION => ACTION_RELOAD, PARAM_CANCEL_ACTION => ACTION_EMPTY)
                        ),
                        TR::t('tv_screen_edit_channels'), 'edit.png');
                }

                if (!$is_removed) {
                    $other_items[] = User_Input_Handler_Registry::create_popup_item_ext(
                        $this->plugin->do_edit_channel_parameters($this, $channel_id),
                        TR::t('tv_screen_edit_channel'), 'check.png');

                    $other_items[] = Control_Factory::menu_separator();

                    $other_items[] = User_Input_Handler_Registry::create_popup_item($this,
                        GUI_EVENT_KEY_INFO, TR::t('channel_info_dlg'), 'info.png');
                }
            }

            if (!$is_yellow_search) {
                // the yellow key does not search here: the search is an ordinary action
                $other_items[] = Control_Factory::menu_separator();
                $other_items[] = User_Input_Handler_Registry::create_popup_item_ext($this->plugin->new_search($this),
                    TR::t('search'), 'search.png');
            }

            // the colour keys are shown always, whatever the remote, as in the media library
            $key_items = array();
            if ($is_fav_row) {
                $key_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_TOGGLE_MOVE,
                    TR::t('tv_screen_toggle_move_title'), PaneParams::fav_button_red);
                $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    $this->toggle_move ? ACTION_ITEM_TOP : ACTION_ITEM_UP,
                    $this->toggle_move ? TR::t('top') : TR::t('left'), PaneParams::fav_button_green);
                $key_items[] = User_Input_Handler_Registry::create_popup_item($this,
                    $this->toggle_move ? ACTION_ITEM_BOTTOM : ACTION_ITEM_DOWN,
                    $this->toggle_move ? TR::t('bottom') : TR::t('right'), PaneParams::fav_button_yellow);
            }

            if ($is_yellow_search) {
                $key_items[] = User_Input_Handler_Registry::create_popup_item_ext($this->plugin->new_search($this),
                    TR::t('search'), PaneParams::fav_button_yellow);
            }

            if ($is_changed_row) {
                $key_items[] = User_Input_Handler_Registry::create_popup_item($this, PLUGIN_FAVORITES_OP_REMOVE,
                    TR::t('delete'), PaneParams::fav_button_blue);
            } else {
                $is_in_favorites = $this->plugin->is_channel_in_order($fav_id, $channel_id);
                $caption = $is_in_favorites ? TR::t('delete_from_favorite') : TR::t('add_to_favorite');
                $action = $is_in_favorites ? PLUGIN_FAVORITES_OP_REMOVE : PLUGIN_FAVORITES_OP_ADD;
                $key_items[] = User_Input_Handler_Registry::create_popup_item($this, $action, $caption, PaneParams::fav_button_blue);
            }

            $menu_items = Control_Factory::compose_popup_menu($other_items, $key_items);
            if ($is_changed_row) {
                // the clearing of the whole row (the CLEAR key) right after the removal of the channel
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_ITEM_DELETE,
                    TR::t('clear_changed'), 'brush.png');
            }
        } else if (self::is_search_group_id(safe_get_value($media_url, COLUMN_GROUP_ID))) {
            // popup menu for the row of a search folder: nothing to edit there
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($this->plugin->new_search($this), TR::t('new_search'), 'search.png');
        } else {
            // popup menu for left side list
            hd_debug_print('in menu side', true);

            // the reload and the choice of the playlist are in the popup menu of the strip (user's request), see
            // Starnet_Entry_Handler::get_topmenu_popup_action(). The strip has no popup menu before r25: the reload
            // and the choice of the playlist stay here there
            if (!is_r25_or_higher()) {
                $this->plugin->playlist_menu_items($this, $menu_items, false);
            }

            // the yellow key searches on the title of a regular category: the search goes last with the key icon,
            // elsewhere it is an ordinary action
            $group_id = safe_get_value($media_url, COLUMN_GROUP_ID);
            $is_yellow_search = self::is_regular_group_id(safe_get_value($media_url, PARAM_GROUP_ID), $fav_id);
            if (!$is_yellow_search) {
                $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($this->plugin->new_search($this),
                    TR::t('search'), 'search.png');

                $menu_items[] = Control_Factory::menu_separator();
            }

            if ($group_id !== null) {
                $confirm_action = Action_Factory::show_confirmation_dialog(
                    TR::t('yes_no_confirm_clear_all_msg'),
                    $this, ACTION_CONFIRM_CLEAR_DLG_APPLY
                );

                if ($group_id === $fav_id && $this->plugin->get_order_count($fav_id)) {
                    $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($confirm_action, TR::t('clear_favorites'), 'brush.png');
                }

                if ($group_id === TV_HISTORY_GROUP_ID && $this->plugin->get_tv_history_count() !== 0) {
                    $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($confirm_action, TR::t('clear_history'), 'brush.png');
                }

                if ($group_id === TV_CHANGED_CHANNELS_GROUP_ID) {
                    $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($confirm_action, TR::t('clear_changed'), 'brush.png');
                }

                $action = $this->plugin->do_edit_list_screen(
                    static::ID,
                    Starnet_Edit_Group_List_Screen::PARAM_EDIT_GROUPS,
                    safe_get_value($media_url, PARAM_GROUP_ID),
                    array(PARAM_END_ACTION => ACTION_RELOAD, PARAM_CANCEL_ACTION => ACTION_EMPTY)
                );
                $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($action,
                    TR::t('tv_screen_edit_groups'), "move.png");

                if ($group_id !== $fav_id &&
                    $group_id !== TV_CHANGED_CHANNELS_GROUP_ID &&
                    $group_id !== TV_HISTORY_GROUP_ID &&
                    $group_id !== VOD_GROUP_ID) {

                    $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
                        $this->plugin->do_edit_list_screen(static::ID,
                            Starnet_Edit_Channel_List_Screen::PARAM_EDIT_CHANNELS, $group_id,
                            array(PARAM_END_ACTION => ACTION_RELOAD, PARAM_CANCEL_ACTION => ACTION_EMPTY)
                        ),
                        TR::t('tv_screen_edit_channels'), 'edit.png');
                }

                $menu_items[] = Control_Factory::menu_separator();
            }

            $this->plugin->epg_select_menu_engine($this, $menu_items);

            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_EDIT_PLAYLIST_SETTINGS, TR::t('setup_playlist'), 'playlist_settings.png');
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_PLUGIN_SETTINGS, TR::t('entry_setup'), 'settings.png');

            $menu_items[] = Control_Factory::menu_separator();

            if ($this->plugin->has_active_provider()) {
                if ($this->plugin->get_active_provider()->hasApiCommand(API_COMMAND_ACCOUNT_INFO)) {
                    // the account info is requested only when the item is chosen: the provider API can stall
                    // (TorrentTV waits for the timeout) and must not delay the popup menu
                    $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                        ACTION_INFO_DLG, TR::t('subscription'), 'info.png');
                }
            }

            if ($is_yellow_search) {
                $menu_items = Control_Factory::compose_popup_menu($menu_items, array(
                    User_Input_Handler_Registry::create_popup_item_ext($this->plugin->new_search($this),
                        TR::t('search'), PaneParams::fav_button_yellow)
                ));
            }
        }

        return Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * @return string
     */
    protected function GetRowsItemsParamsClass()
    {
        $suff = $this->show_caption ? "" : "n";
        return 'RowsItemsParams' . $this->channels_in_row . $suff;
    }

    /**
     * @param string $param_name
     * @return mixed
     */
    protected function GetRowsItemsParams($param_name)
    {
        if (self::$rows_items_consts === null) {
            $rClass = new ReflectionClass('RowsItemsParams');
            self::$rows_items_consts = $rClass->getConstants();
        }

        $sq_param = $param_name . ($this->square_icons ? '_sq' : '');

        return isset(self::$rows_items_consts[$sq_param])
            ? self::$rows_items_consts[$sq_param]
            : self::$rows_items_consts[$param_name];
    }

    /**
     * @return void
     */
    protected function update_new_ui_settings()
    {
        // these decide what get_fav_stickers() builds
        $this->fav_stickers = null;

        $this->show_caption = $this->plugin->get_bool_setting(PARAM_NEWUI_SHOW_CHANNEL_CAPTION);
        $this->channels_in_row = $this->plugin->get_setting(PARAM_NEWUI_ICONS_IN_ROW, 7);
        $this->square_icons = $this->plugin->get_bool_setting(PARAM_NEWUI_SQUARE_ICONS, false);
        $this->show_continues = $this->plugin->get_bool_setting(PARAM_NEWUI_SHOW_CONTINUES);
    }

    /**
     * @param string $item_id
     * @param bool $assoc
     * @return MediaURL|array
     */
    protected static function row_id_decoder($item_id, $assoc = false)
    {
        $vars = array();
        foreach (explode(';', $item_id) as $part) {
            $ar = explode(':', $part, 2);
            if (count($ar) == 2) {
                $vars[$ar[0]] = strtr($ar[1], self::$id_unescape);
            }
        }

        return $assoc ? $vars : MediaURL::make($vars);
    }

    /**
     * Escapes a value of a row or item id: group titles and channel ids may contain ':' and ';',
     * the separators of the id ('group_id:UK: Sports' lost its group id when decoded)
     *
     * @param string $value
     * @return string
     */
    protected static function row_id_escape($value)
    {
        return strtr($value, self::$id_escape);
    }

    /**
     * @param array $items
     * @return string
     */
    protected static function row_id_encoder($items)
    {
        // Plain foreach rather than array_map()/closure over array_keys() and
        // array_values(): three PHP calls per id, and PHP calls are what the
        // 5.3 target is slow at. The hot loops build their ids inline instead.
        $parts = array();
        foreach ($items as $k => $v) {
            $parts[] = $k . ':' . strtr($v, self::$id_escape);
        }

        return implode(';', $parts);
    }
}
