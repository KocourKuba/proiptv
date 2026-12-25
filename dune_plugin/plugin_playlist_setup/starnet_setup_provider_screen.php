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
require_once 'lib/m3u/KnownCatchupSourceTags.php';

///////////////////////////////////////////////////////////////////////////

class Starnet_Setup_Provider_Screen extends Abstract_Controls_Screen
{
    const ID = 'setup_provider_screen';

    const ACTION_COPY_FAVORITE = 'copy_favorite';
    ///////////////////////////////////////////////////////////////////////

    /**
     * Get MediaURL string representation (json encoded)
     *
     * @param string $parent_id
     * @param int $return_index
     * @param string $playlist_id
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
     * @param MediaURL $media_url
     * @return array
     */
    protected function do_get_control_defs($media_url = null, &$plugin_cookies = null)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        $playlist_id = isset($media_url->{PARAM_PLAYLIST_ID}) ? $media_url->{PARAM_PLAYLIST_ID} : $this->plugin->get_active_playlist_id();

        $defs = array();

        $params = array();
        //////////////////////////////////////
        // Cache time

        $caching_range[PHP_INT_MAX] = TR::t('setup_cache_time_never');

        foreach (array(1, 6, 12) as $hour) {
            $caching_range[$hour] = TR::t('setup_cache_time_h__1', $hour);
        }
        foreach (array(24, 48, 96, 168) as $hour) {
            $caching_range[$hour] = TR::t('setup_cache_time_d__1', $hour / 24);
        }

        //////////////////////////////////////
        // Plugin name
        $this->plugin->create_setup_header($defs);

        $has_vod_cache = false;
        $provider = $this->plugin->get_provider($playlist_id);
        if (is_null($provider)) {
            // the provider is disabled in the server config: there is nothing to set up
            Control_Factory::add_label($defs, '', TR::t('err_provider_not_available'), -10);
            return $defs;
        }

        //////////////////////////////////////
        // Account

        Control_Factory::add_image_button($defs, $this, ACTION_EDIT_PROVIDER_DLG, TR::t('edit_account'),
            TR::t('setup_change_settings'), get_image_path('info.png'));

        if ($provider->hasApiCommand(API_COMMAND_GET_VOD)
            && $provider->getConfigValue(CONFIG_VOD_PARSER) !== null) {
            $has_vod_cache = true;
        }

        $provider->check_config_values();

        //////////////////////////////////////
        // Playlists settings

        if (!$provider->getVodOnly()) {
            $pl_idx = $provider->GetPlaylistIptvId();
            $playlists = $provider->GetPlaylistsIptv();
            $pl_names = extract_column($playlists, COLUMN_NAME);
            if (isset($pl_names['default'])) {
                $pl_names['default'] = TR::t('by_default');
            }

            Control_Factory::add_combobox($defs, $this, PARAM_PLAYLIST_IPTV_ID, TR::t('provider_playlist'),
                $pl_idx, $pl_names, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);

            if ($pl_idx === DIRECT_PLAYLIST_ID) {
                //////////////////////////////////////
                // Direct playlist url
                $url = $provider->GetProviderParameter(PARAM_CUSTOM_PLAYLIST_IPTV);
                Control_Factory::add_text_field($defs, $this, PARAM_CUSTOM_PLAYLIST_IPTV, TR::t('direct_url'), $url,
                    false, false, false, true, Control_Factory::SCR_CONTROLS_WIDTH, true);
            } else if ($pl_idx === DIRECT_FILE_PLAYLIST_ID) {
                //////////////////////////////////////
                // Direct playlist file
                $file_path = $provider->GetProviderParameter(PARAM_CUSTOM_FILE_PLAYLIST_IPTV);
                $path_str = string_ellipsis($file_path);
                Control_Factory::add_image_button($defs, $this, ACTION_CHOOSE_FILE, TR::t('select_file'), $path_str, get_image_path('m3u_file.png'));
            } else {
                //////////////////////////////////////
                // Streams settings

                $streams = $provider->GetStreams();
                if (!empty($streams) && count($streams) > 1) {
                    $idx = $provider->GetProviderParameter(MACRO_STREAM_ID);
                    hd_debug_print("streams ($idx): " . json_format_unescaped($streams), true);

                    Control_Factory::add_combobox($defs, $this, api_default::CONTROL_STREAM, TR::t('stream'),
                        $idx, $streams, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
                }

                //////////////////////////////////////
                // Domains settings
                $pl_domains = $provider->GetPlDomains();
                if (!empty($pl_domains) && count($pl_domains) > 1) {
                    $idx = $provider->GetProviderParameter(MACRO_PL_DOMAIN_ID);
                    hd_debug_print("domains ($idx): " . json_format_unescaped($pl_domains), true);

                    Control_Factory::add_combobox($defs, $this, api_default::CONTROL_PL_DOMAIN, TR::t('pl_domain'),
                        $idx, $pl_domains, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
                }

                $api_domains = $provider->GetApiDomains();
                if (!empty($api_domains) && count($api_domains) > 1) {
                    $idx = $provider->GetProviderParameter(MACRO_API_DOMAIN_ID);
                    hd_debug_print("domains ($idx): " . json_format_unescaped($api_domains), true);

                    Control_Factory::add_combobox($defs, $this, api_default::CONTROL_API_DOMAIN, TR::t('api_domain'),
                        $idx, $api_domains, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
                }

                //////////////////////////////////////
                // Servers settings

                $servers = $provider->GetServers();
                if (!empty($servers) && count($servers) > 1) {
                    $idx = $provider->GetProviderParameter(MACRO_SERVER_ID);
                    hd_debug_print("servers ($idx): " . json_format_unescaped($servers), true);

                    Control_Factory::add_combobox($defs, $this, api_default::CONTROL_SERVER, TR::t('server'),
                        $idx, $servers, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
                }

                //////////////////////////////////////
                // Devices settings

                $devices = $provider->GetDevices();
                if (!empty($devices) && count($devices) > 1) {
                    $idx = $provider->GetProviderParameter(MACRO_DEVICE_ID);
                    hd_debug_print("devices ($idx): " . json_format_unescaped($devices), true);

                    Control_Factory::add_combobox($defs, $this, api_default::CONTROL_DEVICE, TR::t('device'),
                        $idx, $devices, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
                }

                //////////////////////////////////////
                // Qualities settings

                $qualities = $provider->GetQualities();
                if (!empty($qualities) && count($qualities) > 1) {
                    $idx = $provider->GetProviderParameter(MACRO_QUALITY_ID);
                    hd_debug_print("qualities ($idx): " . json_format_unescaped($qualities), true);

                    Control_Factory::add_combobox($defs, $this, api_default::CONTROL_QUALITY, TR::t('quality'),
                        $idx, $qualities, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
                }

                //////////////////////////////////////
                // Icon replacements settings

                $icon_replacements = $provider->getConfigValue(CONFIG_ICON_REPLACE);
                if (!empty($icon_replacements)) {
                    $icon_idx = $provider->GetProviderParameter(PARAM_SQUARE_ICON, SwitchOnOff::on);
                    Control_Factory::add_combobox($defs, $this, PARAM_SQUARE_ICON, TR::t('setup_channels_square_icons'),
                        $icon_idx, SwitchOnOff::$translated, Control_Factory::SCR_CONTROLS_WIDTH,
                        $params, true);
                }

                //////////////////////////////////////
                // Playlist mirrors settings

                $playlist_mirrors = $provider->getConfigValue(CONFIG_PLAYLIST_MIRRORS);
                if (!empty($playlist_mirrors)) {
                    $idx = $provider->GetProviderParameter(PARAM_SELECTED_MIRROR);
                    if (empty($idx) || !isset($playlist_mirrors[$idx])) {
                        $idx = key($playlist_mirrors);
                        $provider->SetProviderParameter(PARAM_SELECTED_MIRROR, $idx);
                    }
                    $pairs = array();
                    foreach ($playlist_mirrors as $key => $value) {
                        $pairs[$key] = $key;
                    }
                    Control_Factory::add_combobox($defs, $this, PARAM_SELECTED_MIRROR, TR::t('setup_channels_using_mirror'),
                        $idx, $pairs, Control_Factory::SCR_CONTROLS_WIDTH,
                        $params, true);
                }
            }

            $vod_playlists = $provider->GetPlaylistsVod();
            if (count($vod_playlists)) {
                $use_vod = $this->plugin->get_setting(PARAM_USE_VOD, SwitchOnOff::on);
                Control_Factory::add_image_button($defs, $this, PARAM_USE_VOD,
                    TR::t('setup_use_vod'), SwitchOnOff::translate($use_vod), SwitchOnOff::to_image($use_vod));
            }

            $fav_id = $this->plugin->get_setting(PARAM_USE_COMMON_FAV, SwitchOnOff::off);
            Control_Factory::add_image_button($defs, $this, PARAM_USE_COMMON_FAV,
                TR::t('setup_use_common_fav'), SwitchOnOff::translate($fav_id), SwitchOnOff::to_image($fav_id));

            $param = PARAM_PLAYLIST_CACHE_TIME_IPTV . ($pl_idx === 'default' ? '' : "_$pl_idx");
            $cache_time = $this->plugin->get_setting($param, 1);
            Control_Factory::add_combobox($defs, $this, PARAM_PLAYLIST_CACHE_TIME_IPTV,
                TR::t('setup_cache_time_iptv'), $cache_time,
                $caching_range, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
        } else {
            //////////////////////////////////////
            // Servers of a VOD only provider (MirKino): the server is a part of the VOD api url,
            // the settings above exist only for a provider with a TV playlist

            $servers = $provider->GetServers();
            if (!empty($servers) && count($servers) > 1
                && strpos($provider->GetVodApiTemplate(), MACRO_SERVER_ID) !== false) {
                $idx = $provider->GetProviderParameter(MACRO_SERVER_ID);
                Control_Factory::add_combobox($defs, $this, api_default::CONTROL_SERVER, TR::t('server'),
                    $idx, $servers, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
            }
        }

        if ($has_vod_cache) {
            $cache_time = $this->plugin->get_setting(PARAM_PLAYLIST_CACHE_TIME_VOD, 1);
            Control_Factory::add_combobox($defs, $this, PARAM_PLAYLIST_CACHE_TIME_VOD,
                TR::t('setup_cache_time_vod'), $cache_time,
                $caching_range, Control_Factory::SCR_CONTROLS_WIDTH, $params, true);
        }

        return $defs;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $post_action = null;
        $parent_media_url = MediaURL::decode($user_input->parent_media_url);
        $playlist_id = isset($parent_media_url->playlist_id) ? $parent_media_url->playlist_id : $this->plugin->get_active_playlist_id();
        $provider = $this->plugin->get_provider($playlist_id);
        $control_id = $user_input->control_id;

        switch ($control_id) {
            case GUI_EVENT_KEY_TOP_MENU:
            case GUI_EVENT_KEY_RETURN:
                // the screen object lives as long as the plugin server: the flag is of this visit only.
                // The playlist settings screen decides whether the TV playlist is reloaded (only the active one)
                $ret_action = $this->force_parent_reload ? ACTION_RELOAD : ACTION_REFRESH_SCREEN;
                $this->force_parent_reload = false;
                return self::make_return_action($parent_media_url, $ret_action);

            case ACTION_EDIT_PROVIDER_DLG:
                $defs = array();
                Control_Factory::add_vgap($defs, 20);

                $provider = $this->plugin->get_provider($playlist_id);
                if (is_null($provider)) {
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_provider_not_available'));
                }

                if (empty($name)) {
                    $name = $provider->getName();
                }

                $defs = $provider->GetSetupUI($name, $playlist_id, $this);
                if (empty($defs)) {
                    return null;
                }

                return Action_Factory::show_dialog($defs, "{$provider->getName()} ({$provider->getId()})");

            case ACTION_EDIT_PROVIDER_DLG_APPLY:
                $provider = $this->plugin->get_provider($playlist_id);
                if (is_null($provider)) {
                    return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_provider_not_available'));
                }

                $res = $provider->ApplySetupUI($user_input);
                if (is_array($res)) {
                    return $res;
                }
                $this->force_parent_reload = true;
                break;

            case PARAM_PLAYLIST_CACHE_TIME_IPTV:
                $pl_idx = $provider->GetPlaylistIptvId();
                $param = PARAM_PLAYLIST_CACHE_TIME_IPTV . ($pl_idx === 'default' ? '' : "_$pl_idx");
                $this->plugin->set_setting($param, (int)$user_input->{$control_id});
                break;

            case PARAM_PLAYLIST_CACHE_TIME_VOD:
                $this->plugin->set_setting($control_id, (int)$user_input->{$control_id});
                break;

            case api_default::CONTROL_STREAM:
                $provider->SetStream($user_input->{$control_id});
                $this->force_parent_reload = true;
                break;

            case api_default::CONTROL_PL_DOMAIN:
                $provider->SetPlDomain($user_input->{$control_id});
                $this->force_parent_reload = true;
                break;

            case api_default::CONTROL_API_DOMAIN:
                $provider->SetApiDomain($user_input->{$control_id});
                $this->force_parent_reload = true;
                break;

            case api_default::CONTROL_SERVER:
                $msg = '';
                if (!$provider->SetServer($user_input->{$control_id}, $msg)) {
                    // the provider refused the server: the combo goes back to the current one
                    $post_action = empty($msg)
                        ? Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_set_server'))
                        : Action_Factory::show_title_dialog(TR::t('error'), wrap_string_to_lines($msg, 80));
                    break;
                }

                $this->force_parent_reload = true;
                break;

            case api_default::CONTROL_DEVICE:
                $provider->SetDevices($user_input->{$control_id});
                $this->force_parent_reload = true;
                break;

            case api_default::CONTROL_QUALITY:
                $provider->SetQuality($user_input->{$control_id});
                $this->force_parent_reload = true;
                break;

            case PARAM_PLAYLIST_IPTV_ID:
            case PARAM_CUSTOM_PLAYLIST_IPTV:
            case PARAM_SQUARE_ICON:
            case PARAM_SELECTED_MIRROR:
                $provider->SetProviderParameter($control_id, $user_input->{$control_id});
                $this->force_parent_reload = true;
                break;

            case ACTION_CHOOSE_FILE:
                $media_url = Starnet_Folder_Screen::make_callback_media_url_str(static::ID,
                    array(
                        PARAM_EXTENSION => PLAYLIST_PATTERN,
                        Starnet_Folder_Screen::PARAM_CHOOSE_FILE => ACTION_FILE_SELECTED,
                        Starnet_Folder_Screen::PARAM_ALLOW_NETWORK => smb_tree::is_network_chooser_allowed(),
                        Starnet_Folder_Screen::PARAM_READ_ONLY => true,
                    )
                );

                return Starnet_Folder_Screen::make_chooser_action($media_url, TR::t('select_file'));

            case ACTION_FILE_SELECTED:
                $selected_media_url = MediaURL::decode($user_input->{Starnet_Folder_Screen::PARAM_SELECTED_DATA});
                // a file on a network share is stored with its share, it is mounted (or copied by smbclient) on load
                $file_params = Default_Dune_Plugin::make_file_playlist_params($selected_media_url->{PARAM_FILEPATH});
                $provider->SetProviderParameter(PARAM_CUSTOM_FILE_PLAYLIST_IPTV, $file_params[PARAM_URI]);
                $provider->SetProviderParameter(PARAM_NETWORK_SHARE, $file_params[PARAM_NETWORK_SHARE]);
                $this->force_parent_reload = true;
                break;

            case PARAM_USE_COMMON_FAV:
                $this->plugin->toggle_setting($control_id, false);
                // the favorites of the playlist are in the orders db of the active playlist only: for another
                // playlist the copy would mix them with the favorites of the active one
                if ($playlist_id !== $this->plugin->get_active_playlist_id()) {
                    break;
                }
                $msg = $this->plugin->get_bool_setting(PARAM_USE_COMMON_FAV)
                    ? TR::t('yes_no_confirm_to_cmn_msg')
                    : TR::t('yes_no_confirm_to_pl_msg');
                $post_action = Action_Factory::show_confirmation_dialog($msg, $this, self::ACTION_COPY_FAVORITE);
                break;

            case PARAM_USE_VOD:
                $this->force_parent_reload = true;
                $this->plugin->toggle_setting($control_id, true);
                break;

            case self::ACTION_COPY_FAVORITE:
                if ($playlist_id !== $this->plugin->get_active_playlist_id()) {
                    break;
                }
                $cmn_fav_ids = $this->plugin->get_channels_order(TV_FAV_COMMON_GROUP_ID);
                $pl_fav_ids = $this->plugin->get_channels_order(TV_FAV_GROUP_ID);
                $target = $this->plugin->get_fav_id();
                if ($target === TV_FAV_COMMON_GROUP_ID) {
                    $add_fav_ids = array_diff($pl_fav_ids, $cmn_fav_ids);
                } else {
                    $add_fav_ids = array_diff($cmn_fav_ids, $pl_fav_ids);
                }

                if (!empty($add_fav_ids)) {
                    $this->plugin->bulk_change_channels_order($target, $add_fav_ids, false);
                    $this->force_parent_reload = true;
                }
                break;
        }

        return Action_Factory::reset_controls($this->do_get_control_defs($parent_media_url), $post_action);
    }
}
