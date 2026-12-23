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

///////////////////////////////////////////////////////////////////////////

require_once 'lib/default_dune_plugin.php';
require_once 'lib/dune_last_error.php';
require_once "lib/curl_wrapper.php";

require_once 'starnet_entry_handler.php';
require_once 'starnet_epfs_handler.php';

require_once 'plugin_setup/starnet_setup_plugin_screen.php';
require_once 'plugin_setup/starnet_setup_plugin_interface_screen.php';
require_once 'plugin_setup/starnet_setup_plugin_newui_screen.php';
require_once 'plugin_setup/starnet_setup_epg_interface_screen.php';
require_once 'plugin_setup/starnet_setup_download_screen.php';
require_once 'plugin_setup/starnet_setup_sleep_timer_screen.php';
require_once 'plugin_setup/starnet_setup_folders_screen.php';
require_once 'plugin_setup/starnet_setup_ext_screen.php';

require_once 'plugin_playlist_setup/starnet_setup_interface_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_interface_newui_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_category_icons_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_category_view_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_epg_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_playback_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_provider_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_playlist_screen.php';
require_once 'plugin_playlist_setup/starnet_setup_simple_iptv_screen.php';

require_once 'screens_tv/starnet_tv_groups_screen.php';
require_once 'screens_tv/starnet_tv_changed_channels_screen.php';
require_once 'screens_tv/starnet_tv.php';
require_once 'screens_tv/starnet_tv_channel_list_screen.php';
require_once 'screens_tv/starnet_tv_favorites_screen.php';
require_once 'screens_tv/starnet_tv_history_screen.php';
require_once 'screens_tv/starnet_edit_hidden_list_screen.php';
require_once 'screens_tv/starnet_edit_group_list_screen.php';
require_once 'screens_tv/starnet_edit_channel_list_screen.php';

require_once 'screens_common/starnet_folder_screen.php';
require_once 'screens_common/starnet_edit_playlists_screen.php';
require_once 'screens_common/starnet_xmltv_sources_dialog.php';
require_once 'screens_common/starnet_json_sources_dialog.php';
require_once 'screens_common/starnet_edit_providers_list_screen.php';
require_once 'screens_vod/starnet_vod_libraries_screen.php';
require_once 'screens_vod/starnet_vod_merged_search_screen.php';
require_once 'screens_vod/starnet_vod_merged_search_history_screen.php';
require_once 'screens_vod/starnet_vod_merged_rows_screen.php';
require_once 'screens_vod/starnet_vod_auth_dialog.php';
require_once 'screens_vod/starnet_vod_categories_screen.php';

class Starnet_Plugin extends Default_Dune_Plugin
{
    /**
     * @param object $plugin_cookies
     * @throws Exception
     */
    public function __construct(&$plugin_cookies)
    {
        parent::__construct();

        $this->plugin_cookies = $plugin_cookies;

        if (is_r22_or_higher()) {
            ini_set('memory_limit', safe_get_value($plugin_cookies,PARAM_COOKIE_MEMORY_LIMIT, '256M'));
        }

        User_Input_Handler_Registry::get_instance()->register_handler(new Starnet_Entry_Handler($this));

        $this->iptv = new Starnet_Tv($this);

        // TV screens
        $this->create_screen(new Starnet_Tv_Groups_Screen($this));
        $this->create_screen(new Starnet_Tv_Channel_List_Screen($this));
        $this->create_screen(new Starnet_Tv_Favorites_Screen($this));
        $this->create_screen(new Starnet_Tv_History_Screen($this));
        $this->create_screen(new Starnet_Tv_Changed_Channels_Screen($this));

        // plugin setup screens
        $this->create_screen(new Starnet_Setup_Plugin_Screen($this));
        $this->create_screen(new Starnet_Setup_Plugin_Interface_Screen($this));
        $this->create_screen(new Starnet_Setup_Plugin_NewUI_Screen($this));
        $this->create_screen(new Starnet_Setup_Epg_Interface_Screen($this));
        $this->create_screen(new Starnet_Setup_Folders_Screen($this));
        $this->create_screen(new Starnet_Setup_Download_Screen($this));
        $this->create_screen(new Starnet_Setup_Sleep_Timer_Screen($this));
        $this->create_screen(new Starnet_Setup_Ext_Screen($this));


        // playlist setup screen
        $this->create_screen(new Starnet_Setup_Interface_Screen($this));
        $this->create_screen(new Starnet_Setup_Category_Icons_Screen($this));
        $this->create_screen(new Starnet_Setup_Category_View_Screen($this));
        $this->create_screen(new Starnet_Setup_Interface_NewUI_Screen($this));
        $this->create_screen(new Starnet_Setup_Playlist_Screen($this));
        $this->create_screen(new Starnet_Setup_Epg_Screen($this));
        $this->create_screen(new Starnet_Setup_Playback_Screen($this));
        $this->create_screen(new Starnet_Setup_Provider_Screen($this));
        $this->create_screen(new Starnet_Setup_Simple_IPTV_Screen($this));

        $this->create_screen(new Starnet_Folder_Screen($this));
        $this->create_screen(new Starnet_Edit_Playlists_Screen($this));
        User_Input_Handler_Registry::get_instance()->register_handler(new Starnet_Xmltv_Sources_Dialog($this));
        User_Input_Handler_Registry::get_instance()->register_handler(new Starnet_Json_Sources_Dialog($this));
        User_Input_Handler_Registry::get_instance()->register_handler(new Starnet_Vod_Auth_Dialog($this));
        $this->create_screen(new Starnet_Edit_Providers_List_Screen($this));
        $this->create_screen(new Starnet_Vod_Libraries_Screen($this));
        $this->create_screen(new Starnet_Vod_Merged_Search_Screen($this));
        $this->create_screen(new Starnet_Vod_Merged_Search_History_Screen($this));
        $this->create_screen(new Starnet_Vod_Merged_Rows_Screen($this));
        $this->create_screen(new Starnet_Vod_Categories_Screen($this));
        $this->create_screen(new Starnet_Edit_Hidden_List_Screen($this));
        $this->create_screen(new Starnet_Edit_Group_List_Screen($this));
        $this->create_screen(new Starnet_Edit_Channel_List_Screen($this));

        Starnet_Epfs_Handler::init($this, $plugin_cookies);

        $this->init_screen_view_parameters();
        if (HD::get_manifest_info_value('debug')) {
            $plugin_cookies->{PARAM_COOKIE_ENABLE_DEBUG} = SwitchOnOff::on;
        }

        $native_indexer = Epg_Manager_Xmltv::can_use_helper();

        hd_print_separator();
        hd_print('Plugin name:             ' . HD::get_manifest_info_value('app_caption'));
        hd_print('Plugin version:          ' . HD::get_manifest_info_value('app_version'));
        hd_print('Plugin date:             ' . HD::get_manifest_info_value('app_release_date'));
        hd_print('LocalTime:               ' . format_datetime('Y-m-d H:i', time()));
        hd_print('TimeZone:                ' . getTimeZone());
        hd_print('NewUI support:           ' . SwitchOnOff::to_def(is_rows_api_supported()));
        hd_print('NewUI enabled:           ' . SwitchOnOff::to_def(Starnet_Epfs_Handler::$enabled));
        hd_print('Ext EPG support:         ' . SwitchOnOff::to_def(is_ext_epg_supported()));
        hd_print('Native XMLTV indexer:    ' . SwitchOnOff::to_def($native_indexer) . ($native_indexer ? '' : ' (' . Epg_Manager_Xmltv::get_helper_reason() . ')'));
        hd_print('Debug log enabled:       ' . safe_get_value($plugin_cookies,PARAM_COOKIE_ENABLE_DEBUG, SwitchOnOff::off));

        print_sysinfo();

        hd_print('Plugin loading complete.');
    }
}
