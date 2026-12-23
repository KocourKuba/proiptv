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

require_once 'starnet_vod_list_screen.php';
require_once 'lib/abstract_preloaded_regular_screen.php';
require_once 'lib/user_input_handler_registry.php';
require_once 'lib/vod/vod_category.php';

class Starnet_Vod_Category_List_Screen extends Abstract_Preloaded_Regular_Screen
{
    const ID = 'vod_category_list';

    const ACTION_VOD_PLAYLIST_SELECTED = 'vod_playlist_selected';
    const ACTION_VOD_CATEGORY_MODE_SELECTED = 'vod_category_mode_selected';
    const ACTION_OPEN_FILTER = 'category_list_open_filter';
    const ACTION_SHOW_SEARCH = 'category_list_show_search';
    const ACTION_EDIT_CATEGORIES = 'edit_vod_categories';
    const ACTION_CATEGORIES_CHANGED = 'vod_categories_changed';

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        $actions = $this->do_get_action_map();
        if (safe_get_value($media_url, Starnet_Vod_Libraries_Screen::PARAM_FROM_LIBRARIES)) {
            // opened from the media libraries dialog: RETURN closes the categories and shows the dialog again with
            // the focus on this media library
            $actions[GUI_EVENT_KEY_RETURN] = Action_Factory::close_and_run(
                Starnet_Vod_Libraries_Screen::make_show_dialog_action(safe_get_value($media_url, PARAM_PLAYLIST_ID)));
        }

        return $actions;
    }

    /**
     * @return array
     */
    protected function do_get_action_map()
    {
        hd_debug_print(null, true);

        $actions[GUI_EVENT_KEY_ENTER] = Action_Factory::open_folder();
        $actions[GUI_EVENT_KEY_STOP] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_STOP);
        $actions[GUI_EVENT_TIMER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER);
        $actions[GUI_EVENT_KEY_CLEAR] = User_Input_Handler_Registry::create_action($this, ACTION_ITEMS_CLEAR);
        $actions[GUI_EVENT_KEY_POPUP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU);

        // the filter and the search are keys, not items of the list
        $filter = $this->plugin->vod->get_special_groups()->get(VOD_FILTER_GROUP_ID);
        if (!empty($filter) && !$filter[ACTION_DISABLED]) {
            $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this, self::ACTION_OPEN_FILTER,
                TR::t(VOD_FILTER_GROUP_CAPTION));
        }
        $search = $this->plugin->vod->get_special_groups()->get(VOD_SEARCH_GROUP_ID);
        if (!empty($search) && !$search[ACTION_DISABLED]) {
            $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this, self::ACTION_SHOW_SEARCH,
                TR::t(VOD_SEARCH_GROUP_CAPTION));
        }

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        // a screen closed over the catalog: it has the same media url and no regular folder to update
        if ($user_input->control_id === ACTION_INVALIDATE && $this->plugin->is_vod_rows_enabled()) {
            return Action_Factory::invalidate_folders(array(self::make_group_media_url_str(VOD_GROUP_ID)));
        }

        $parent_media_url = MediaURL::decode($user_input->parent_media_url);
        if ($user_input->control_id === self::ACTION_OPEN_FILTER) {
            return Starnet_Vod_Filter_Screen::make_show_history_action(safe_get_value($parent_media_url, PARAM_PLAYLIST_ID));
        }

        if ($user_input->control_id === self::ACTION_SHOW_SEARCH) {
            return Starnet_Vod_Search_Screen::make_show_history_action(safe_get_value($parent_media_url, PARAM_PLAYLIST_ID));
        }

        if (!isset($user_input->selected_media_url)) {
            hd_debug_print('user input selected media url not set', true);
            return null;
        }

        $selected_media_url = MediaURL::decode($user_input->selected_media_url);
        $group_id = safe_get_value($selected_media_url, COLUMN_GROUP_ID);

        switch ($user_input->control_id) {
            case self::ACTION_VOD_PLAYLIST_SELECTED:
                $provider = $this->plugin->vod->get_provider();
                if (is_null($provider) || !isset($user_input->{LIST_IDX})
                    || $user_input->{LIST_IDX} === $provider->GetPlaylistVodId()) {
                    break;
                }

                hd_debug_print("select vod playlist: " . $user_input->{LIST_IDX});
                $provider->SetProviderParameter(PARAM_PLAYLIST_VOD_ID, $user_input->{LIST_IDX});
                return User_Input_Handler_Registry::create_action($this, ACTION_RELOAD);

            case self::ACTION_VOD_CATEGORY_MODE_SELECTED:
                if (!isset($user_input->{LIST_IDX})
                    || $user_input->{LIST_IDX} === $this->plugin->vod->get_category_mode()) {
                    break;
                }

                hd_debug_print("select vod category mode: " . $user_input->{LIST_IDX});
                $this->plugin->vod->set_category_mode($user_input->{LIST_IDX});
                return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE);

            case ACTION_RELOAD:
                hd_debug_print('reload categories');
                // the library shown may belong to another playlist than the active one ('ProIPTV media libraries'):
                // that library is reloaded, the TV playlist is not touched, as in Starnet_Vod_Catalog_Screen
                $playlist_id = safe_get_value($parent_media_url, PARAM_PLAYLIST_ID);
                if (!empty($playlist_id) && $playlist_id !== $this->plugin->get_active_playlist_id()) {
                    $context = $this->plugin->get_vod_context($playlist_id, true);
                    if (!is_null($context) && $context->enabled) {
                        return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE);
                    }

                    return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('err_vod_not_available'));
                }

                if ($this->plugin->init_vod_context(true)) {
                    return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE);
                }

                $this->plugin->reset_channels();
                $actions[] = User_Input_Handler_Registry::create_screen_action(Starnet_Tv_Groups_Screen::ID, ACTION_RELOAD);
                $actions[] = Action_Factory::close_and_run();
                return Action_Factory::composite($actions);

            case GUI_EVENT_TIMER:
                $error = Dune_Last_Error::get_last_error(LAST_ERROR_VOD_LIST);
                if (empty($error)) break;

                // the library needs the one-time code (the server rejected the tokens): the list is loaded then
                $auth_action = $this->plugin->vod->get_auth_action(User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE));
                if (!is_null($auth_action)) {
                    return $auth_action;
                }

                return Action_Factory::show_title_dialog(TR::t('err_load_playlist'), $error);

            case self::ACTION_EDIT_CATEGORIES:
                return Starnet_Vod_Categories_Screen::make_show_dialog_action(static::ID, self::ACTION_CATEGORIES_CHANGED);

            case self::ACTION_CATEGORIES_CHANGED:
            case ACTION_INVALIDATE:
                $range = $this->get_folder_range($parent_media_url, 0, $plugin_cookies);
                return Action_Factory::update_regular_folder($range, true, -1);

            case GUI_EVENT_KEY_POPUP_MENU:
                return $this->create_popup_menu($group_id);

            case ACTION_ITEMS_CLEAR:
                if ($group_id !== VOD_HISTORY_GROUP_ID || $this->plugin->get_all_vod_history_count() === 0) break;

                return Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'),
                    $this, ACTION_CONFIRM_CLEAR_DLG_APPLY);

            case ACTION_CONFIRM_CLEAR_DLG_APPLY:
                if ($group_id === VOD_HISTORY_GROUP_ID) {
                    $this->plugin->clear_all_vod_history();
                    return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE);
                }

                if ($group_id === VOD_FAV_GROUP_ID) {
                    $this->plugin->change_vod_favorites(ACTION_ITEMS_CLEAR, null);
                    return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE);
                }

                if ($group_id === VOD_LIST_GROUP_ID) {
                    $this->plugin->remove_channels_order(VOD_LIST_GROUP_ID);
                    $this->plugin->vod->toggle_special_group(VOD_LIST_GROUP_ID, true);
                    return User_Input_Handler_Registry::create_action($this, ACTION_INVALIDATE);
                }
                break;

            default:
                break;
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function get_all_folder_items(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        if (!$this->plugin->vod->fetchVodCategories()) {
            hd_debug_print('Error: Fetch categories');
            return array();
        }

        // the categories as the user arranged them, a hidden parent is still found in the full index
        $category_index = $this->plugin->vod->get_shown_category_index();
        $category_list = array_values($category_index);
        if (isset($media_url->category_id) && !isset($category_index[$media_url->category_id])) {
            $category_index = $this->plugin->vod->getCategoryIndex();
        }

        $items = array();

        if (isset($media_url->category_id)) {
            if ($media_url->category_id !== VOD_GROUP_ID) {
                if (!isset($category_index[$media_url->category_id])) {
                    hd_debug_print("Error: parent category (id: $media_url->category_id) not found.");
                    return array();
                }

                $parent_category = $category_index[$media_url->category_id];
                $category_list = $parent_category->get_sub_categories();
            } else {
                foreach ($this->plugin->vod->get_special_groups() as $group) {
                    if (empty($group) || $group[ACTION_DISABLED]) continue;

                    $skip = false;
                    $color = DEF_LABEL_TEXT_COLOR_WHITE;
                    $item_detailed_info = $group[COLUMN_TITLE];

                    switch ($group[COLUMN_GROUP_ID]) {
                        case VOD_FAV_GROUP_ID:
                            $cnt = $this->plugin->get_order_count(VOD_FAV_GROUP_ID);
                            if (!$cnt) {
                                $skip = true;
                                break;
                            }

                            $color = DEF_LABEL_TEXT_COLOR_GOLD;
                            $item_detailed_info = TR::t('vod_screen_group_info__2', TR::t(VOD_FAV_GROUP_CAPTION), $cnt);
                            break;

                        case VOD_HISTORY_GROUP_ID:
                            $cnt = $this->plugin->get_all_vod_history_count();
                            if ($cnt === 0) {
                                $skip = true;
                                break;
                            }

                            $color = DEF_LABEL_TEXT_COLOR_TURQUOISE;
                            $item_detailed_info = TR::t('vod_screen_group_info__2', TR::t(VOD_HISTORY_GROUP_CAPTION), $cnt);
                            break;

                        case VOD_LIST_GROUP_ID:
                            $provider = $this->plugin->vod->get_provider();
                            if (empty($provider) || !Default_Dune_Plugin::is_provider_m3u_vod($provider)) {
                                $skip = true;
                                break;
                            }
                            $cnt = $this->plugin->get_order_count(VOD_LIST_GROUP_ID);
                            if (!$cnt) {
                                $skip = true;
                                break;
                            }

                            $color = DEF_LABEL_TEXT_COLOR_VIOLET;
                            $item_detailed_info = TR::t('vod_screen_group_info__2', TR::t('movie_list'), $cnt);
                            break;

                        case VOD_FILTER_GROUP_ID:
                        case VOD_SEARCH_GROUP_ID:
                            // green and yellow keys of the screen
                            $skip = true;
                            break;

                        default:
                            break;
                    }

                    if ($skip) continue;

                    hd_debug_print('special group: ' . Default_Dune_Plugin::get_group_media_url_str($group[COLUMN_GROUP_ID]), true);

                    $items[] = array(
                        PluginRegularFolderItem::media_url => Default_Dune_Plugin::get_group_media_url_str($group[COLUMN_GROUP_ID]),
                        PluginRegularFolderItem::caption => TR::t($group[COLUMN_TITLE]),
                        PluginRegularFolderItem::view_item_params => array(
                            ViewItemParams::item_caption_color => $color,
                            ViewItemParams::icon_path => $group[COLUMN_ICON],
                            ViewItemParams::item_detailed_icon_path => $group[COLUMN_ICON],
                            ViewItemParams::item_detailed_info => $item_detailed_info,
                        )
                    );
                }
            }
        }

        if (empty($category_list)) {
            return $items;
        }

        foreach ($category_list as $category) {
            $category_id = $category->get_id();
            if (!is_null($category->get_sub_categories())) {
                $media_url_str = self::make_group_media_url_str($category_id);
            } else {
                $media_url_str = self::make_movies_media_url_str($category);
            }

            $items[] = array(
                PluginRegularFolderItem::media_url => $media_url_str,
                PluginRegularFolderItem::caption => $category->get_caption(),
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::item_caption_color => DEF_LABEL_TEXT_COLOR_WHITE,
                    ViewItemParams::icon_path => $category->get_icon_path(),
                    ViewItemParams::item_detailed_icon_path => $category->get_icon_path(),
                )
            );
        }

        return $items;
    }

    /**
     * Get MediaURL string representation (json encoded)
     * *
     * @param string $category_id
     * @return false|string
     */
    public static function make_group_media_url_str($category_id)
    {
        return MediaURL::encode(Vod_Context::add_playlist_id(array(PARAM_SCREEN_ID => static::ID, PARAM_GROUP_ID => VOD_GROUP_ID, 'category_id' => $category_id,)));
    }

    /**
     * Movie list of a category without sub categories
     *
     * @param Vod_Category $category
     * @return false|string
     */
    public static function make_movies_media_url_str($category)
    {
        $category_id = $category->get_id();
        if ($category->get_parent() !== null
            && $category_id !== Vod_Category::FLAG_ALL_MOVIES
            && $category_id !== Vod_Category::FLAG_ALL_SERIALS
            && $category_id !== Vod_Category::FLAG_SEARCH
            && $category_id !== Vod_Category::FLAG_FILTER) {
            return Starnet_Vod_Movie_List_Screen::make_vod_media_url_str($category->get_parent()->get_id(), $category_id);
        }

        return Starnet_Vod_Movie_List_Screen::make_vod_media_url_str($category_id, null);
    }

    /**
     * Items of the popup menu to select the source of the categories: the provider m3u vod playlist and
     * the category list mode. The handler gets ACTION_VOD_PLAYLIST_SELECTED and ACTION_VOD_CATEGORY_MODE_SELECTED
     *
     * @param array $menu_items
     * @param Default_Dune_Plugin $plugin
     * @param User_Input_Handler $handler
     * @return void
     */
    public static function add_source_menu_items(&$menu_items, $plugin, $handler)
    {
        // provider m3u vod playlists to switch between, the current one is checked
        $provider = $plugin->vod->get_provider();
        $vod_playlists = is_null($provider) || !Default_Dune_Plugin::is_provider_m3u_vod($provider)
            ? null : $provider->GetPlaylistsVod();
        if (count($vod_playlists) > 1) {
            $current = $provider->GetPlaylistVodId();
            foreach ($vod_playlists as $key => $playlist) {
                $name = $key === PARAM_DEFAULT_CONFIG_PLAYLIST_ID ? TR::t('by_default') : safe_get_value($playlist, COLUMN_NAME, $key);
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
                    self::ACTION_VOD_PLAYLIST_SELECTED,
                    $name,
                    (string)$key === $current ? 'check.png' : null,
                    array(LIST_IDX => (string)$key)
                );
            }

            $menu_items[] = Control_Factory::menu_separator();
        }

        // category list modes of the vod (genres, types, ...), the current one is checked
        $category_modes = $plugin->vod->get_category_modes();
        if (count($category_modes) > 1) {
            $current = $plugin->vod->get_category_mode();
            foreach ($category_modes as $mode => $caption) {
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
                    self::ACTION_VOD_CATEGORY_MODE_SELECTED,
                    TR::t('vod_categories_by__1', $caption),
                    (string)$mode === $current ? 'check.png' : null,
                    array(LIST_IDX => (string)$mode)
                );
            }

            $menu_items[] = Control_Factory::menu_separator();
        }

        // order and visibility of the categories of the current list variant, the handler gets ACTION_EDIT_CATEGORIES
        if ($plugin->vod->has_arranged_categories()) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($handler,
                self::ACTION_EDIT_CATEGORIES, TR::t('vod_categories_edit'), 'edit.png');
            $menu_items[] = Control_Factory::menu_separator();
        }
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_LIST_1X11_INFO,
        VIEW_LIST_2X11_SMALL_INFO,
        VIEW_LIST_3X11_NO_INFO,
    );

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// Protected methods

    /**
     * @param string $group_id
     * @return array
     */
    protected function create_popup_menu($group_id)
    {
        $title = TR::t('playlist_vod_reload');
        $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, ACTION_RELOAD, $title, 'refresh.png');

        $menu_items[] = Control_Factory::menu_separator();

        self::add_source_menu_items($menu_items, $this->plugin, $this);

        $clear_action =Action_Factory::show_confirmation_dialog(TR::t('yes_no_confirm_clear_all_msg'),
            $this, ACTION_CONFIRM_CLEAR_DLG_APPLY);

        if ($group_id === VOD_FAV_GROUP_ID && $this->plugin->get_order_count(VOD_FAV_GROUP_ID)) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($clear_action, TR::t('clear_favorites'), 'brush.png');
        }

        if ($group_id === VOD_HISTORY_GROUP_ID && $this->plugin->get_all_vod_history_count() !== 0) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($clear_action, TR::t('clear_history'), 'brush.png');
        }

        if ($group_id === VOD_LIST_GROUP_ID && $this->plugin->get_order_count(VOD_LIST_GROUP_ID)) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item_ext($clear_action, TR::t('clear_list'), 'brush.png');
        }

        return Action_Factory::show_popup_menu($menu_items);
    }
}
