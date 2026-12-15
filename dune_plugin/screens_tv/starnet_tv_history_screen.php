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

class Starnet_Tv_History_Screen extends Abstract_Preloaded_Regular_Screen
{
    /**
     * The classic view takes the colour key items of the popup menu from the action map, and the bottom key hints
     * too: when the menu opens for a channel in favorites the blue key is captioned "Remove from favorites" and a
     * timer brings the usual caption back, as the shell tells nothing when the selection moves
     *
     * @var bool
     */
    private $blue_removes_fav = false;

    /**
     * @var bool the action map with "Remove from favorites" is set, the timer has to restore the usual one
     */
    private $blue_restore_pending = false;

    const BLUE_RESTORE_MS = 1000;

    const ID = 'tv_history';

    ///////////////////////////////////////////////////////////////////////

    /**
     * Get MediaURL string representation (json encoded)
     *
     * @param string $group_id
     * @return false|string
     */
    public static function make_group_media_url_str($group_id)
    {
        return MediaURL::encode(array(PARAM_SCREEN_ID => static::ID, PARAM_GROUP_ID => $group_id));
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

        $action_play = User_Input_Handler_Registry::create_action($this, ACTION_PLAY_ITEM);

        $actions[GUI_EVENT_KEY_ENTER] = $action_play;
        $actions[GUI_EVENT_KEY_PLAY] = $action_play;

        $actions[GUI_EVENT_KEY_RETURN] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN);
        $actions[GUI_EVENT_KEY_TOP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_TOP_MENU);
        $actions[GUI_EVENT_TIMER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER);

        if ($this->plugin->get_tv_history_count() !== 0) {
            $add_to_favorite = User_Input_Handler_Registry::create_action($this, ACTION_ADD_FAV,
                $this->blue_removes_fav ? TR::t('delete_from_favorite') : TR::t('add_to_favorite'));
            $remove = User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DELETE, TR::t('delete'));

            $actions[GUI_EVENT_KEY_CLEAR] = $remove;
            $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);

            $actions[GUI_EVENT_KEY_B_GREEN] = $remove;
            $actions[GUI_EVENT_KEY_D_BLUE] = $add_to_favorite;
            $actions[GUI_EVENT_KEY_DUNE] = $add_to_favorite; // FAV1
        }

        $this->plugin->add_shortcuts_handlers($this, $actions);

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        // before the selected item check: an empty folder has no selected item, but it must still be possible to leave it
        if ($user_input->control_id === GUI_EVENT_KEY_RETURN || $user_input->control_id === GUI_EVENT_KEY_TOP_MENU) {
            $actions = array(Action_Factory::close_and_run());
            if ($this->force_parent_reload) {
                $this->force_parent_reload = false;
                hd_debug_print('Force parent reload', true);
                $actions[] = User_Input_Handler_Registry::create_screen_action(Starnet_Tv_Groups_Screen::ID, ACTION_INVALIDATE);
            }
            return Action_Factory::composite($actions);
        }

        // a new php process: the popup menu, the favorites and the playback query the playlist db
        if ($user_input->control_id !== GUI_EVENT_TIMER) {
            $this->plugin->ensure_channels_loaded($plugin_cookies);
        }

        if ($user_input->control_id === GUI_EVENT_TIMER) {
            if (!$this->blue_restore_pending) {
                return null;
            }

            // the usual caption of the blue key, see $blue_removes_fav
            $this->blue_restore_pending = false;
            return Action_Factory::change_behaviour($this->do_get_action_map());
        }

        if (!isset($user_input->selected_media_url)) {
            hd_debug_print('user input selected media url not set', true);
            return null;
        }

        $fav_id = $this->plugin->get_fav_id();
        $parent_media_url = MediaURL::decode($user_input->parent_media_url);
        $selected_media_url = MediaURL::decode($user_input->selected_media_url);

        switch ($user_input->control_id) {
            case ACTION_PLAY_ITEM:
                return $this->play_tv_channel($selected_media_url, $plugin_cookies);

            case ACTION_ITEM_DELETE:
                $this->force_parent_reload = true;
                $this->plugin->erase_tv_history($selected_media_url->{PARAM_CHANNEL_ID});
                if ($this->plugin->get_tv_history_count() === 0) {
                    return User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN);
                }
                break;

            case ACTION_CONFIRM_CLEAR_DLG_APPLY:
                $this->force_parent_reload = true;
                $this->plugin->clear_tv_history();
                if ($this->plugin->get_tv_history_count() !== 0) break;

                return User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN);

            case ACTION_ADD_FAV:
                $this->force_parent_reload = true;
                $is_favorite = $this->plugin->is_channel_in_order($fav_id, $selected_media_url->{PARAM_CHANNEL_ID});
                $opt_type = $is_favorite ? PLUGIN_FAVORITES_OP_REMOVE : PLUGIN_FAVORITES_OP_ADD;
                $message = $is_favorite ? TR::t('deleted_from_favorite') : TR::t('added_to_favorite');
                // change_tv_favorites() changes the order itself; its action (null when nothing plays) runs after the dialog
                $fav_action = $this->plugin->change_tv_favorites($opt_type, $selected_media_url->{PARAM_CHANNEL_ID});
                return Action_Factory::show_title_dialog(TR::t('information'), $message, $fav_action);

            case GUI_EVENT_KEY_POPUP_MENU:
                $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
                    $this->plugin->jump_to_channel($selected_media_url->{PARAM_CHANNEL_ID}),
                    TR::t('jump_to_channel'), 'goto.png');

                $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext(
                    Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'), $this, ACTION_CONFIRM_CLEAR_DLG_APPLY),
                    TR::t('clear_history_title'), 'brush.png');

                $popup = Action_Factory::show_popup_menu($menu_items);
                if (!$this->plugin->is_channel_in_order($fav_id, $selected_media_url->{PARAM_CHANNEL_ID})) {
                    return $popup;
                }

                // the blue key item of the menu says "Remove from favorites" for a channel in favorites
                $this->blue_removes_fav = true;
                $action_map = $this->do_get_action_map();
                $this->blue_removes_fav = false;
                $this->blue_restore_pending = true;
                return Action_Factory::change_behaviour($action_map, self::BLUE_RESTORE_MS, $popup);

            case ACTION_SHORTCUT:
                return self::close_and_run_screen_action(Starnet_Tv_Groups_Screen::ID, ACTION_SHORTCUT,
                    array(COLUMN_PLAYLIST_ID => $user_input->{COLUMN_PLAYLIST_ID}));

            case ACTION_RELOAD:
                hd_debug_print('Action reload', true);
                return self::close_and_run_screen_action(Starnet_Tv_Groups_Screen::ID, ACTION_RELOAD);
        }

        return $this->invalidate_current_folder($parent_media_url, $plugin_cookies, $user_input->sel_ndx);
    }

    /**
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        // a new php process asks for the open screen again without the entry handler
        $this->plugin->ensure_channels_loaded($plugin_cookies);

        $items = array();
        // without the playlist channels get_channel_info() fails for every history entry
        if (!$this->plugin->is_playlist_channels_loaded()) {
            return $items;
        }

        $now = time();
        foreach ($this->plugin->get_tv_history() as $history_row) {
            hd_debug_print(json_encode($history_row), true);
            $channel_id = $history_row[COLUMN_CHANNEL_ID];
            $channel_ts = $history_row[COLUMN_TIMESTAMP];
            $channel_info = $this->plugin->get_channel_info($channel_id);
            if (empty($channel_info)) continue;

            $prog_info = $this->plugin->get_epg_info($channel_id, $channel_ts);
            $description = '';
            if (empty($prog_info) || !isset($prog_info[PluginTvEpgProgram::start_tm_sec])) {
                // no epg for the channel: it is still listed, by its name (the NewUI history row shows it too)
                $title = $channel_info[COLUMN_SHOW_TITLE];
                if ($channel_ts > 0) {
                    $title .= ' | ' . date('j.m H:i', $channel_ts);
                }
            } else if ($channel_ts > 0) {
                // program epg available
                $title = $prog_info[PluginTvEpgProgram::name];
                $start_tm = $prog_info[PluginTvEpgProgram::start_tm_sec];
                $epg_len = $prog_info[PluginTvEpgProgram::end_tm_sec] - $start_tm;
                if ($epg_len > 0 && $channel_ts >= $now - $channel_info[COLUMN_ARCHIVE] * 86400 - 60) {
                    $progress = max(0.01, min(1.0, round(($channel_ts - $start_tm) / $epg_len, 2))) * 100;
                    $title = "$title | " . date('j.m H:i', $channel_ts) . " [$progress%]";
                    $description = "{$channel_info[COLUMN_SHOW_TITLE]}|{$prog_info[PluginTvEpgProgram::description]}";
                }
            } else {
                $title = $prog_info[PluginTvEpgProgram::name];
            }

            $icon_url = $this->plugin->get_channel_picon($channel_info, true);

            $items[] = array(
                PluginRegularFolderItem::media_url => MediaURL::encode(
                    array(
                        PARAM_CHANNEL_ID => $channel_id,
                        PARAM_GROUP_ID => TV_HISTORY_GROUP_ID,
                        PARAM_ARCHIVE_TM => $channel_ts
                    )
                ),
                PluginRegularFolderItem::caption => $title,
                PluginRegularFolderItem::starred => false,
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::icon_path => $icon_url,
                    ViewItemParams::item_detailed_icon_path => $icon_url,
                    ViewItemParams::item_detailed_info => $description,
                ),
            );
        }

        return $items;
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_LIST_1X11_SMALL_INFO,
        VIEW_LIST_1X11_INFO,
    );
}
