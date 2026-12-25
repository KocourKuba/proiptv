<?php
/**
 * The MIT License (MIT)
 *
 * @Author: Andrii Kopyniak
 * Modification and improvements: sharky72 (https://github.com/KocourKuba)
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

require_once 'lib/abstract_regular_screen.php';
require_once 'lib/user_input_handler_registry.php';
require_once 'lib/smb_tree.php';
require_once 'lib/hd.php';
require_once 'lib/curl_wrapper.php';

class Starnet_Folder_Screen extends Abstract_Regular_Screen
{
    const ID = 'file_list';
    const ACTION_FS = 'fs_action';
    const ACTION_SELECT_FOLDER = 'select_folder';
    const ACTION_RESET = 'reset_folder';
    const ACTION_CREATE_FOLDER = 'create_folder';
    const ACTION_GET_FOLDER_NAME_DLG = 'get_folder_name';
    const ACTION_DO_MKDIR = 'do_mkdir';
    const ACTION_SMB_SETUP = 'smb_setup';
    const ACTION_NEW_SMB_DATA = 'new_smb_data';
    const ACTION_SAVE_SMB_SETUP = 'save_smb_setup';
    const ACTION_RELOAD_IMAGE_FOLDER = 'reload_image_folder';
    const ACTION_CHOOSER_RESULT = 'chooser_result';
    const ACTION_CHOOSER_RESOLVED = 'chooser_resolved';
    const ACTION_OPEN_CHOOSER = 'open_chooser';

    const SELECTED_TYPE_NFS = 'nfs';
    const SELECTED_TYPE_SMB = 'smb';
    const SELECTED_TYPE_SMB_FOLDER = 'smb_folder';
    const SELECTED_TYPE_NFS_FOLDER = 'nfs_folder';
    const SELECTED_TYPE_NETWORK = 'network';
    const SELECTED_TYPE_STORAGE = 'storage';
    const SELECTED_TYPE_INTERNAL = 'internal';
    const SELECTED_TYPE_FOLDER = 'folder';
    const SELECTED_TYPE_FILE = 'file';
    const SELECTED_TYPE_IMAGE_LIB = 'imagelib';
    const SELECTED_TYPE_RECENT_FOLDER = 'recent';
    const SELECTED_TYPE_NETWORK_CHOOSER = 'network_chooser';

    // special folders
    const MOUNT_ROOT_PATH = '/tmp/mnt';
    const STORAGE_MOUNT_PATH = '/tmp/mnt/storage';
    const NFS_MOUNT_PATH = '/tmp/mnt/network';
    const SMB_MOUNT_PATH = '/tmp/mnt/smb';
    const SDCARD_PATH = '/sdcard';
    const IMAGELIB_PATH = '/imagelib';
    const RECENT_FOLDER = '$$recent$$';
    const NETWORK_CHOOSER = '$$network$$';

    const PARAM_CHOOSE_FOLDER = 'choose_folder';
    const PARAM_CHOOSE_FILE = 'choose_file';
    const PARAM_RESET_ACTION = 'reset_action';
    const PARAM_ADD_PARAMS = 'add_params';
    const PARAM_SELECTED_DATA = 'selected_data';
    const PARAM_ALLOW_NETWORK = 'allow_network';
    const PARAM_ALLOW_IMAGE_LIB = 'allow_image_lib';
    const PARAM_READ_ONLY = 'read_only';
    const PARAM_NEW_USER = 'new_user';
    const PARAM_NEW_PASSWORD = 'new_password';
    const PARAM_SIZE = 'size';
    const PARAM_CHOOSER_DATA = 'chooser_data';
    const PARAM_CHOOSER_TITLE = 'chooser_title';
    // windows of this screen to close after the firmware chooser opened from it (smb folders of Android TV)
    const PARAM_CLOSE_COUNT = 'close_count';

    protected $imagelib_cache_path;

    /**
     * @param Default_Dune_Plugin $plugin
     */
    public function __construct(Default_Dune_Plugin $plugin)
    {
        parent::__construct($plugin);
        $this->imagelib_cache_path = get_slash_trailed_path(get_data_path(self::IMAGELIB_PATH));
    }

    /**
     * @return bool true if the firmware file chooser can be used, its result needs fs_ctl (r25+)
     */
    public static function is_firmware_chooser_supported()
    {
        return is_choose_file_supported() && is_fs_ctl_supported();
    }

    /**
     * Opens a file or folder chooser for a media url made by make_callback_media_url_str().
     * On r25+ the firmware choose_file dialog is used, the chosen url is resolved to a path by fs_ctl and
     * the source screen gets the same callback (PARAM_SELECTED_DATA with PARAM_FILEPATH/PARAM_CAPTION) as
     * from this screen. Older firmware and the image library, which the dialog does not have, still open this
     * screen. The dialog can not have plugin keys: PARAM_RESET_ACTION is used only by this screen.
     *
     * @param string $media_url_str
     * @param string $title
     * @return array
     */
    public static function make_chooser_action($media_url_str, $title)
    {
        $media_url = MediaURL::decode($media_url_str);
        if (!self::is_firmware_chooser_supported() || !empty($media_url->{self::PARAM_ALLOW_IMAGE_LIB})) {
            return Action_Factory::open_folder($media_url_str, $title);
        }

        $choose_folder = !empty($media_url->{self::PARAM_CHOOSE_FOLDER});
        $extensions = (!$choose_folder && !empty($media_url->{PARAM_EXTENSION}))
            ? explode('|', $media_url->{PARAM_EXTENSION})
            : array();
        $allow_network = (bool)$media_url->{self::PARAM_ALLOW_NETWORK};

        $post_action = User_Input_Handler_Registry::create_screen_action(self::ID, self::ACTION_CHOOSER_RESULT, null,
            array(self::PARAM_CHOOSER_DATA => $media_url_str));

        hd_debug_print("Use firmware file chooser: $media_url_str", true);
        return Action_Factory::choose_file($title, $extensions, $choose_folder,
            $choose_folder && empty($media_url->{self::PARAM_READ_ONLY}), true, $post_action,
            $allow_network, $allow_network);
    }

    /**
     * Same as make_chooser_action() for a popup menu item: the chooser is opened by this screen handler after
     * the menu is closed. The firmware file chooser started directly from a popup menu shows no network folders.
     *
     * @param string $media_url_str
     * @param string $title
     * @return array|null
     */
    public static function make_popup_chooser_action($media_url_str, $title)
    {
        return User_Input_Handler_Registry::create_screen_action(self::ID, self::ACTION_OPEN_CHOOSER, null,
            array(self::PARAM_CHOOSER_DATA => $media_url_str, self::PARAM_CHOOSER_TITLE => $title));
    }

    /**
     * @param object $user_input post_action input of the firmware file chooser
     * @return array|null
     */
    protected function do_chooser_result($user_input)
    {
        hd_debug_print(null, true);

        $data = MediaURL::decode($user_input->{self::PARAM_CHOOSER_DATA});
        $url = get_choose_file_url($user_input);
        if ($url === null) {
            hd_debug_print("File chooser canceled", true);
            // opened from this screen: it stays open
            return isset($data->{self::PARAM_CLOSE_COUNT}) ? null : self::make_chooser_end_action($data);
        }

        hd_debug_print("File chooser result: $url", true);
        if (smb_tree::is_smbclient_access() && choose_file_url_to_path($url) === null) {
            // Android TV: no mounting, a smb location is kept as smb://server/share/path for smbclient
            $error = '';
            return self::make_chooser_selected_action($data, smb_tree::chooser_url_to_smb_uri($url, $error), $error);
        }

        $resolve = Action_Factory::resolve_chosen_file($user_input,
            User_Input_Handler_Registry::create_action($this, self::ACTION_CHOOSER_RESOLVED, null,
                array(self::PARAM_CHOOSER_DATA => $user_input->{self::PARAM_CHOOSER_DATA})));
        if ($resolve !== null) {
            return $resolve;
        }

        return self::make_chooser_selected_action($data, choose_file_url_to_path($url), '');
    }

    /**
     * @param object $user_input post_action input of fs_ctl resolve_url
     * @return array|null
     */
    protected function do_chooser_resolved($user_input)
    {
        hd_debug_print(null, true);

        $data = MediaURL::decode($user_input->{self::PARAM_CHOOSER_DATA});
        return self::make_chooser_selected_action($data, get_fs_ctl_resolved_path($user_input),
            safe_get_value($user_input, 'fs_ctl_error', ''));
    }

    /**
     * @param MediaURL $data
     * @param string|null $path
     * @param string $error
     * @return array|null
     */
    protected static function make_chooser_selected_action($data, $path, $error)
    {
        $close_count = isset($data->{self::PARAM_CLOSE_COUNT}) ? (int)$data->{self::PARAM_CLOSE_COUNT} : null;
        if (empty($path)) {
            hd_debug_print("Chosen location has no usable path: $error");
            // the caller closed its dialog for the chooser: closing the error shows it again.
            // Opened from this screen: it stays open
            return Action_Factory::show_title_dialog(TR::t('err_mount'), empty($error) ? TR::t('err_error_file_not_found') : $error,
                $close_count === null ? self::make_chooser_end_action($data) : null);
        }

        hd_debug_print("Chosen path: $path", true);
        $choose_folder = !empty($data->{self::PARAM_CHOOSE_FOLDER});
        $path = rtrim($path, '/');
        $data->{PARAM_FILEPATH} = $path;
        $data->{PARAM_CAPTION} = basename($path);
        if ($choose_folder) {
            $data->{PARAM_TYPE} = self::SELECTED_TYPE_FOLDER;
        } else {
            $data->{PARAM_TYPE} = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        }

        unset($data->{self::PARAM_CLOSE_COUNT});
        $action = User_Input_Handler_Registry::create_screen_action($data->{PARAM_SOURCE_WINDOW_ID},
            $choose_folder ? $data->{self::PARAM_CHOOSE_FOLDER} : $data->{self::PARAM_CHOOSE_FILE},
            '',
            array(self::PARAM_SELECTED_DATA => $data->get_media_url_string()));

        // opened from this screen: its windows are closed first, as after a file chosen in it
        return Action_Factory::replace_path($close_count, null, $action);
    }

    /**
     * Same as leaving this screen with RETURN
     *
     * @param MediaURL $data
     * @return array|null
     */
    protected static function make_chooser_end_action($data)
    {
        if (!isset($data->{PARAM_SOURCE_WINDOW_ID}, $data->{PARAM_END_ACTION})) {
            return null;
        }

        return User_Input_Handler_Registry::create_screen_action($data->{PARAM_SOURCE_WINDOW_ID},
            $data->{PARAM_END_ACTION}, null, array(PARAM_ACTION_ID => $data->{PARAM_ACTION_ID}));
    }

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        return $this->do_get_action_map($media_url);
    }

    /**
     * @param MediaURL $media_url
     * @return array
     */
    protected function do_get_action_map(MediaURL $media_url)
    {
        hd_debug_print(null, true);
        hd_debug_print($media_url, true);

        $fs_action = User_Input_Handler_Registry::create_action($this, self::ACTION_FS);
        $actions[GUI_EVENT_KEY_ENTER] = $fs_action;
        // SETUP leaves the whole chooser: the caller gets its end action, as after RETURN from the first window
        $actions[GUI_EVENT_KEY_SETUP] = Action_Factory::replace_path($media_url->{PARAM_WINDOW_COUNTER}, null,
            self::make_chooser_end_action($media_url));

        $actions[GUI_EVENT_KEY_RETURN] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN);
        $actions[GUI_EVENT_KEY_TOP_MENU] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_TOP_MENU);

        if (empty($media_url->{PARAM_FILEPATH})) {
            $allow_network = safe_get_value($media_url, self::PARAM_ALLOW_NETWORK, false);
            if ($allow_network && !is_android()) {
                $actions[GUI_EVENT_KEY_B_GREEN] = User_Input_Handler_Registry::create_action($this,
                    self::ACTION_SMB_SETUP, TR::t('folder_screen_smb_settings'));
            }

            if ($media_url->{self::PARAM_RESET_ACTION}) {
                $actions[GUI_EVENT_KEY_D_BLUE] = User_Input_Handler_Registry::create_action($this,
                    self::ACTION_RESET, TR::t('reset_default'));
            }
        } else {
            if (!empty($media_url->{self::PARAM_CHOOSE_FOLDER})) {
                $actions[GUI_EVENT_KEY_A_RED] = User_Input_Handler_Registry::create_action($this,
                    ACTION_OPEN_FOLDER, TR::t('folder_screen_open_folder'));

                if (!isset($media_url->{self::PARAM_READ_ONLY})) {
                    $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this,
                        self::ACTION_GET_FOLDER_NAME_DLG, TR::t('folder_screen_create_folder'));
                }

                $select_folder = User_Input_Handler_Registry::create_action($this,
                    self::ACTION_SELECT_FOLDER, TR::t('select_folder'));

                $actions[GUI_EVENT_KEY_D_BLUE] = $select_folder;
                $actions[GUI_EVENT_KEY_SELECT] = $select_folder;
            }

            if (safe_get_value($media_url, self::PARAM_ALLOW_IMAGE_LIB, false)
                && $media_url->{PARAM_FILEPATH} === $this->imagelib_cache_path) {
                $actions[GUI_EVENT_KEY_C_YELLOW] = User_Input_Handler_Registry::create_action($this,
                    self::ACTION_RELOAD_IMAGE_FOLDER, TR::t('refresh'));
            }

            if ($media_url->{PARAM_FILEPATH} !== self::STORAGE_MOUNT_PATH &&
                $media_url->{PARAM_FILEPATH} !== self::NFS_MOUNT_PATH &&
                $media_url->{PARAM_FILEPATH} !== self::SMB_MOUNT_PATH &&
                $media_url->{PARAM_FILEPATH} !== self::SDCARD_PATH . "/DuneHD") {

                $actions[GUI_EVENT_TIMER] = User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER);
            }
        }

        return $actions;
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $parent_media_url = MediaURL::decode($user_input->parent_media_url);

        switch ($user_input->control_id) {
            case GUI_EVENT_TIMER:
                $actions = $this->do_get_action_map($parent_media_url);
                if (isset($parent_media_url->{PARAM_FILEPATH})
                    && $parent_media_url->{PARAM_FILEPATH} !== self::SMB_MOUNT_PATH
                    && $parent_media_url->{PARAM_FILEPATH} !== self::NFS_MOUNT_PATH) {
                    $invalidate = Action_Factory::invalidate_all_folders($plugin_cookies, array($user_input->parent_media_url));
                } else {
                    $invalidate = null;
                }

                return Action_Factory::change_behaviour($actions, 1000, $invalidate);

            case GUI_EVENT_KEY_TOP_MENU:
            case GUI_EVENT_KEY_RETURN:
                // only leaving the first window of the chooser returns to the caller: the windows of the
                // subfolders carry the same end action with a greater window counter
                $target_action = null;
                if ((int)safe_get_value($parent_media_url, PARAM_WINDOW_COUNTER, 1) <= 1) {
                    $target_action = self::make_chooser_end_action($parent_media_url);
                }

                return Action_Factory::close_and_run($target_action);

            case self::ACTION_FS:
                return $this->do_action_fs($user_input);

            case self::ACTION_SELECT_FOLDER:
                return $this->do_select_folder($user_input);

            case self::ACTION_RESET:
                return $this->do_reset_action($user_input);

            case self::ACTION_RELOAD_IMAGE_FOLDER:
                return $this->do_reload_folder($user_input, $plugin_cookies);

            case self::ACTION_GET_FOLDER_NAME_DLG:
                return $this->do_get_folder_name_dlg();

            case self::ACTION_CREATE_FOLDER:
                return Action_Factory::close_dialog_and_run(User_Input_Handler_Registry::create_action($this, self::ACTION_DO_MKDIR));

            case self::ACTION_DO_MKDIR:
                return $this->do_mkdir($user_input);

            case ACTION_OPEN_FOLDER:
                return $this->do_open_folder($user_input);

            case self::ACTION_NEW_SMB_DATA:
                return $this->do_new_smb_data($user_input);

            case self::ACTION_SMB_SETUP:
                return $this->do_smb_setup();

            case self::ACTION_SAVE_SMB_SETUP:
                return $this->do_save_smb_setup($user_input);

            case self::ACTION_OPEN_CHOOSER:
                return self::make_chooser_action($user_input->{self::PARAM_CHOOSER_DATA}, $user_input->{self::PARAM_CHOOSER_TITLE});

            case self::ACTION_CHOOSER_RESULT:
                return $this->do_chooser_result($user_input);

            case self::ACTION_CHOOSER_RESOLVED:
                return $this->do_chooser_resolved($user_input);
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function get_folder_range(MediaURL $media_url, $from_ndx, &$plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print("from_ndx: $from_ndx, MediaURL: " . $media_url->get_media_url_string(true), true);

        $new_media_url = $media_url->duplicate();
        $new_media_url->{PARAM_WINDOW_COUNTER}++;
        $new_media_url->{smb_tree::PARAM_ERR} = false;

        $allow_network = safe_get_value($new_media_url, self::PARAM_ALLOW_NETWORK, false);

        $filepath = isset($new_media_url->{PARAM_FILEPATH}) ? $new_media_url->{PARAM_FILEPATH} : false;
        if (empty($filepath)) {
            if (isset($new_media_url->{PARAM_RECENT_FOLDER})) {
                $dir[] = self::RECENT_FOLDER;
            }
            $dir[] = self::IMAGELIB_PATH;
            $dir[] = self::MOUNT_ROOT_PATH;
            if (is_android()) {
                $dir[] = self::SDCARD_PATH;
            }
            if ($allow_network && smb_tree::is_smbclient_access() && self::is_firmware_chooser_supported()) {
                // Android TV can not mount the shares: their files are chosen in the firmware chooser
                $dir[] = self::NETWORK_CHOOSER;
            }
        } else {
            $dir[] = $filepath;
        }

        hd_debug_print('dir: ' . json_format_unescaped($dir), true);
        $files_list = $this->get_file_list($new_media_url, $dir);
        $show_empty = !safe_get_value($new_media_url, self::PARAM_CHOOSE_FILE, false);

        $items = array();
        foreach ($files_list as $item_type => $item) {
            if (!empty($filepath) && is_array($item)) {
                ksort($item);
            }

            hd_debug_print("Item type: $item_type", true);
            foreach ($item as $k => $v) {
                hd_debug_print("Folder key: $k, value: " . json_encode($v), true);
                $detailed_icon = '';
                if ($item_type === self::SELECTED_TYPE_SMB) {
                    // one media url object serves all items: clear the mount error and the login of the previous share
                    $new_media_url->{smb_tree::PARAM_ERR} = false;
                    unset($new_media_url->{smb_tree::PARAM_USER}, $new_media_url->{smb_tree::PARAM_PASSWORD});
                    $caption = $v[smb_tree::PARAM_FOLDERNAME];
                    $filepath = $k;
                    $icon_file = self::get_folder_icon(self::SELECTED_TYPE_SMB_FOLDER);
                    $info = TR::t('folder_screen_smb__2', $caption, $v[smb_tree::PARAM_IP]);
                    $type = self::SELECTED_TYPE_FOLDER;
                    $new_media_url->{smb_tree::PARAM_IP} = $v[smb_tree::PARAM_IP];
                    $new_media_url->{smb_tree::PARAM_PROTOCOL} = false;
                    if (!empty($v[smb_tree::PARAM_USER])) {
                        $new_media_url->{smb_tree::PARAM_USER} = $v[smb_tree::PARAM_USER];
                    }
                    if (!empty($v[smb_tree::PARAM_PASSWORD])) {
                        $new_media_url->{smb_tree::PARAM_PASSWORD} = $v[smb_tree::PARAM_PASSWORD];
                    }
                    if (isset($v[smb_tree::PARAM_ERR])) {
                        $info = TR::t('err_error_smb__1', $v[smb_tree::PARAM_ERR]);
                        $new_media_url->{smb_tree::PARAM_ERR} = $v[smb_tree::PARAM_ERR];
                    }
                } else if ($item_type === self::SELECTED_TYPE_NFS) {
                    // one media url object serves all items: clear the mount error and the login of the previous share
                    $new_media_url->{smb_tree::PARAM_ERR} = false;
                    unset($new_media_url->{smb_tree::PARAM_USER}, $new_media_url->{smb_tree::PARAM_PASSWORD});
                    $caption = $v[smb_tree::PARAM_FOLDERNAME];
                    $filepath = $k;
                    $icon_file = self::get_folder_icon(self::SELECTED_TYPE_NFS_FOLDER);
                    $info = TR::t('folder_screen_nfs__2', $caption, $v[smb_tree::PARAM_IP]);
                    $type = self::SELECTED_TYPE_FOLDER;
                    $new_media_url->{smb_tree::PARAM_IP} = $v[smb_tree::PARAM_IP];
                    $new_media_url->{smb_tree::PARAM_PROTOCOL} = $v[smb_tree::PARAM_PROTOCOL];
                    if (isset($v[smb_tree::PARAM_ERR])) {
                        $info = TR::t('err_error_nfs__1', $v[smb_tree::PARAM_ERR]);
                        $new_media_url->{smb_tree::PARAM_ERR} = $v[smb_tree::PARAM_ERR];
                    }
                } else if ($item_type === self::SELECTED_TYPE_IMAGE_LIB) {
                    $caption = $v[smb_tree::PARAM_FOLDERNAME];
                    $filepath = $k;
                    $icon_file = self::get_folder_icon(self::SELECTED_TYPE_IMAGE_LIB);
                    $type = self::SELECTED_TYPE_FOLDER;
                    $info = TR::t('folder_screen_folder__1', $caption);
                } else if ($item_type === self::RECENT_FOLDER) {
                    $caption = $v[smb_tree::PARAM_FOLDERNAME];
                    $filepath = $k;
                    $icon_file = self::get_folder_icon(self::RECENT_FOLDER);
                    $type = self::SELECTED_TYPE_FOLDER;
                    $info = TR::t('folder_screen_folder__1', $caption);
                } else if ($item_type === self::SELECTED_TYPE_FOLDER) {
                    if ($k === self::SELECTED_TYPE_NETWORK) {
                        // nothing is mounted on Android TV
                        if (!$allow_network || smb_tree::is_smbclient_access()) continue;
                        $caption = TR::load('folder_screen_nfs_mounts');
                    } else if ($k === self::SELECTED_TYPE_SMB) {
                        if (!$allow_network || smb_tree::is_smbclient_access()) continue;
                        $caption = TR::load('folder_screen_smb_mounts');
                    } else if ($k === self::SELECTED_TYPE_NETWORK_CHOOSER) {
                        $caption = TR::load('folder_screen_net_folders');
                    } else if ($k === self::SELECTED_TYPE_STORAGE) {
                        $caption = TR::load('storage');
                    } else if ($k === self::SELECTED_TYPE_INTERNAL) {
                        $caption = TR::load('internal');
                    } else if ($k === self::SELECTED_TYPE_IMAGE_LIB) {
                        if (!safe_get_value($new_media_url, self::PARAM_ALLOW_IMAGE_LIB, false)) continue;
                        $caption = TR::load('image_libs');
                    } else if ($k === self::SELECTED_TYPE_RECENT_FOLDER) {
                        $caption = TR::load('last_folder');
                    } else {
                        $caption = $k;
                    }

                    if ($new_media_url->{self::PARAM_CHOOSE_FOLDER} !== false) {
                        if (empty($new_media_url->{PARAM_EXTENSION})) {
                            $info = TR::t('folder_screen_select__1', $caption);
                        } else {
                            $info = TR::t('folder_screen_select_file_shows__2', $caption, TR::load($show_empty ? 'yes' : 'no'));
                        }
                    } else {
                        $info = TR::t('folder_screen_folder__1', $caption);
                    }
                    $filepath = $v[PARAM_FILEPATH];
                    $icon_file = self::get_folder_icon($k, $filepath);
                    $type = ($k === self::SELECTED_TYPE_NETWORK_CHOOSER) ? $k : $item_type;
                } else if ($item_type === self::SELECTED_TYPE_FILE) {
                    if (empty($new_media_url->{PARAM_EXTENSION})) {
                        continue;
                    }

                    $caption = $k;
                    $filepath = $v[PARAM_FILEPATH];
                    $size = format_size($v[self::PARAM_SIZE]);
                    $icon_file = self::get_file_icon($filepath);
                    $path_parts = pathinfo($caption);
                    $info = TR::t('folder_screen_select_file__2', $caption, $size);
                    $detailed_icon = $icon_file;

                    if (!isset($path_parts[PARAM_EXTENSION])
                        || !preg_match('/^(' . $new_media_url->{PARAM_EXTENSION} . ')$/i', $path_parts[PARAM_EXTENSION])) {
                        // skip extension not in allowed list
                        continue;
                    }

                    $type = $new_media_url->{PARAM_EXTENSION};
                } else {
                    // Unknown type. Not supported - not shown
                    continue;
                }

                if (empty($detailed_icon)) {
                    $detailed_icon = str_replace('small_icons', 'large_icons', $icon_file);
                }

                $new_media_url->{PARAM_CAPTION} = $caption;
                $new_media_url->{PARAM_FILEPATH} = $filepath;
                $new_media_url->{PARAM_TYPE} = $type;
                $items[] = array(
                    PluginRegularFolderItem::caption => $caption,
                    PluginRegularFolderItem::media_url => $new_media_url->get_media_url_string(),
                    PluginRegularFolderItem::view_item_params => array(
                        ViewItemParams::icon_path => $icon_file,
                        ViewItemParams::item_detailed_info => $info,
                        ViewItemParams::item_detailed_icon_path => $detailed_icon
                    )
                );
            }
        }

        if (empty($items)) {
            if (isset($new_media_url->{PARAM_EXTENSION})) {
                $info = TR::t('folder_screen_select_file_shows__2', $new_media_url->{PARAM_CAPTION}, TR::load($show_empty ? 'yes' : 'no'));
            } else {
                $info = TR::t('folder_screen_select__1', $new_media_url->{PARAM_CAPTION});
            }
            $items[] = array(
                PluginRegularFolderItem::media_url => '',
                PluginRegularFolderItem::caption => '',
                PluginRegularFolderItem::view_item_params => array(
                    ViewItemParams::icon_path => 'gui_skin://small_icons/info.aai',
                    ViewItemParams::item_detailed_icon_path => 'gui_skin://large_icons/info.aai',
                    ViewItemParams::item_detailed_info => $info,
                )
            );
        }

        return array(
            PluginRegularFolderRange::total => count($items),
            PluginRegularFolderRange::more_items_available => false,
            PluginRegularFolderRange::from_ndx => 0,
            PluginRegularFolderRange::count => count($items),
            PluginRegularFolderRange::items => $items
        );
    }

    /**
     * @inheritDoc
     */
    protected $folder_view_ids = array(
        VIEW_LIST_1X11_SMALL_INFO,
        VIEW_LIST_2X11_SMALL_INFO,
        VIEW_ICONS_5X3_CAPTION,
        VIEW_ICONS_4X3_CAPTION,
    );

    /////////////////////////////////////////////////////////////////////////////////////////////
    /// protected methods

    /**
     * @param MediaURL $media_url
     * @param array|string $path
     * @return array
     */
    protected function get_file_list($media_url, $path)
    {
        hd_debug_print(null, true);
        hd_debug_print(json_encode($path), true);

        $show_empty = !safe_get_value($media_url, self::PARAM_CHOOSE_FILE, false);

        if (!is_array($path)) {
            $dirs[] = $path;
        } else {
            $dirs = $path;
        }

        $smb_shares = new smb_tree();
        $fileData[self::SELECTED_TYPE_FOLDER] = array();
        $fileData[self::SELECTED_TYPE_FILE] = array();
        foreach ($dirs as $dir) {
            //hd_debug_print("get_file_list dir: $dir", true);
            if ($dir === self::SMB_MOUNT_PATH) {
                if (is_limited_apk()) {
                    $info = 1;
                } else {
                    $info = $this->plugin->get_parameter(PARAM_SMB_SETUP, 1);
                }

                $s[self::SELECTED_TYPE_SMB] = $smb_shares->get_mount_all_smb($info);
                hd_debug_print('smb: ' . json_format_unescaped($s), true);
                return $s;
            }

            if ($dir === self::NFS_MOUNT_PATH) {
                $s[self::SELECTED_TYPE_NFS] = smb_tree::get_mount_nfs();
                hd_debug_print('nfs: ' . json_format_unescaped($s), true);
                return $s;
            }

            if ($dir === $this->imagelib_cache_path) {
                $s = array();
                foreach (Default_Dune_Plugin::$image_libs->get_values() as $item) {
                    $img_path = "$this->imagelib_cache_path{$item[PARAM_NAME]}";
                    create_path($img_path);
                    $s[self::SELECTED_TYPE_IMAGE_LIB][$img_path][smb_tree::PARAM_FOLDERNAME] = $item[PARAM_NAME];
                }
                return $s;
            }

            if ($dir === self::SDCARD_PATH) {
                $fileData[self::SELECTED_TYPE_FOLDER][self::SELECTED_TYPE_INTERNAL][PARAM_FILEPATH] = get_slash_trailed_path($dir);
                continue;
            }

            if ($dir === self::IMAGELIB_PATH) {
                $fileData[self::SELECTED_TYPE_FOLDER][self::SELECTED_TYPE_IMAGE_LIB][PARAM_FILEPATH] = $this->imagelib_cache_path;
                continue;
            }

            if ($dir === self::NETWORK_CHOOSER) {
                $fileData[self::SELECTED_TYPE_FOLDER][self::SELECTED_TYPE_NETWORK_CHOOSER][PARAM_FILEPATH] = self::NETWORK_CHOOSER;
                continue;
            }

            if($dir === self::RECENT_FOLDER) {
                if (is_dir($media_url->{PARAM_RECENT_FOLDER})) {
                    $fileData[self::SELECTED_TYPE_FOLDER][self::SELECTED_TYPE_RECENT_FOLDER][PARAM_FILEPATH] = get_slash_trailed_path($media_url->{PARAM_RECENT_FOLDER});
                }
                continue;
            }

            if (basename(dirname($dir)) === self::SELECTED_TYPE_IMAGE_LIB) {
                foreach (Default_Dune_Plugin::$image_libs->get_values() as $lib) {
                    if (basename($dir) !== $lib[PARAM_NAME]) continue;

                    $files = glob("$dir/*");
                    if (!empty($files)) {
                        // already unpacked
                        break;
                    }

                    $package_name = get_temp_path($lib['package']);
                    if (!file_exists($package_name)) {
                        $res = Curl_Wrapper::getInstance()->download_file($lib['url'], $package_name);
                        if (!$res) {
                            hd_debug_print("can't download image pack: $package_name");
                            break;
                        }
                    }

                    $cmd = "unzip -oq '$package_name' -d '$dir' 2>&1";
                    /** @var int $ret */
                    system($cmd, $ret);
                    if ($ret !== 0) {
                        hd_debug_print("Failed to unpack $package_name (error code: $ret)");
                        break;
                    }
                }
            }

            $handle = @opendir($dir);
            if (!$handle) {
                continue;
            }

            while (false !== ($file = readdir($handle))) {
                if ($file === "." || $file === ".." || strtolower($file) === 'lost.dir') continue;

                $absolute_filepath = $dir . '/' . $file;
                if (is_dir($absolute_filepath) === false) {
                    $fileData[self::SELECTED_TYPE_FILE][$file][self::PARAM_SIZE] = filesize($absolute_filepath);
                    $fileData[self::SELECTED_TYPE_FILE][$file][PARAM_FILEPATH] = $absolute_filepath;
                } else if ($absolute_filepath !== self::MOUNT_ROOT_PATH . "/D") {
                    $pattern = str_replace(array('[', ']', '{', '}'), array('\[', '\]', '\{', '\}'), $absolute_filepath);
                    $files = glob("$pattern/*");
                    if (empty($files) && !$show_empty) {
                        hd_debug_print("Skip empty dir: $absolute_filepath", true);
                        continue;
                    }

                    $fileData[self::SELECTED_TYPE_FOLDER][$file][PARAM_FILEPATH] = $absolute_filepath;
                }
            }
            closedir($handle);
        }
        return $fileData;
    }

    /**
     * @param string $folder_type
     * @param string $filepath
     * @return string
     */
    protected static function get_folder_icon($folder_type, $filepath = "")
    {
        if ($folder_type === self::SELECTED_TYPE_STORAGE) {
            $folder_icon = get_image_path('hdd_device.png');
        } else if ($folder_type === self::SELECTED_TYPE_INTERNAL) {
            $folder_icon = get_image_path('builtin_memory.png');
        } else if ($folder_type === self::SELECTED_TYPE_SMB || $folder_type === self::SELECTED_TYPE_NETWORK_CHOOSER) {
            $folder_icon = get_image_path('smb.png');
        } else if ($folder_type === self::SELECTED_TYPE_SMB_FOLDER) {
            $folder_icon = get_image_path('smb_folder.png');
        } else if ($folder_type === self::SELECTED_TYPE_NETWORK || $folder_type === self::SELECTED_TYPE_NFS_FOLDER) {
            $folder_icon = get_image_path('nfs_folder.png');
        } else if ($folder_type === self::SELECTED_TYPE_IMAGE_LIB) {
            $folder_icon = get_image_path('image_folder.png');
        } else if ($folder_type === self::SELECTED_TYPE_RECENT_FOLDER) {
            $folder_icon = get_image_path('recent_folder.png');
        } else if (preg_match('|' . self::STORAGE_MOUNT_PATH . '/usb_storage_[^/]+$|', $filepath)) {
            $folder_icon = get_image_path('usb_device.png');
        } else if (preg_match('|' . self::STORAGE_MOUNT_PATH . '/[^/]+$|', $filepath)) {
            $folder_icon = get_image_path('hdd_device.png');
        } else {
            $folder_icon = get_image_path('folder_icon.png');
        }

        hd_debug_print("folder type: $folder_type, icon: $folder_icon", true);
        return $folder_icon;
    }

    /**
     * @param string $ref
     * @return string
     */
    protected static function get_file_icon($ref)
    {
        if (preg_match('/\.(' . AUDIO_PATTERN . ')$/i', $ref)) {
            $file_icon = get_image_path('audio_file.png');
        } else if (preg_match('/\.(' . VIDEO_PATTERN . ')$/i', $ref)) {
            $file_icon = get_image_path('video_file.png');
        } else if (preg_match('/\.(' . IMAGE_PREVIEW_PATTERN . ')$/i', $ref)) {
            $file_icon = $ref;
        } else if (preg_match('/\.(' . IMAGE_PATTERN . ')$/i', $ref)) {
            $file_icon = get_image_path('image_file.png');
        } else if (preg_match('/\.(' . PLAYLIST_PATTERN . ')$/i', $ref)) {
            $file_icon = get_image_path('playlist_file.png');
        } else if (preg_match('/\.(' . EPG_PATTERN . ')$/i', $ref)) {
            $file_icon = 'gui_skin://small_icons/subtitles_settings.aai';
        } else if (preg_match('/\.txt$/i', $ref)) {
            $file_icon = 'gui_skin://small_icons/language_settings.aai';
        } else if (preg_match('/\.zip$/i', $ref)) {
            $file_icon = get_image_path('zip_file.png');
        } else {
            $file_icon = get_image_path('unknown_file.png');
        }

        return $file_icon;
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function do_action_fs($user_input)
    {
        hd_debug_print(null, true);

        $selected_media_url = MediaURL::decode($user_input->selected_media_url);
        if ($selected_media_url->{PARAM_TYPE} === self::SELECTED_TYPE_NETWORK_CHOOSER) {
            return $this->open_network_chooser($user_input);
        }

        if ($selected_media_url->{PARAM_TYPE} === self::SELECTED_TYPE_FOLDER) {
            $caption = $selected_media_url->{PARAM_CAPTION};
            if ($selected_media_url->{smb_tree::PARAM_ERR} === false) {
                return Action_Factory::open_folder($user_input->selected_media_url, $caption);
            }

            $defs = array();
            // listing items carry the share address in 'ip' and the nfs protocol in 'protocol'
            if (!empty($selected_media_url->{smb_tree::PARAM_PROTOCOL})) {
                Control_Factory::add_multiline_label($defs, TR::t('err_mount'), $selected_media_url->{smb_tree::PARAM_ERR}, 3);
                Control_Factory::add_label($defs, TR::t('folder_screen_nfs'), $selected_media_url->{PARAM_CAPTION});
                Control_Factory::add_label($defs, TR::t('folder_screen_nfs_ip'), $selected_media_url->{smb_tree::PARAM_IP});
                Control_Factory::add_label($defs, TR::t('folder_screen_nfs_protocol'), $selected_media_url->{smb_tree::PARAM_PROTOCOL});
                Control_Factory::add_ok_button($defs);
                return Action_Factory::show_dialog($defs, TR::t('err_error_nfs'));
            }

            Control_Factory::add_multiline_label($defs, TR::t('err_mount'), $selected_media_url->{smb_tree::PARAM_ERR}, 4);
            Control_Factory::add_label($defs, TR::t('folder_screen_smb'), $selected_media_url->{PARAM_CAPTION});
            Control_Factory::add_label($defs, TR::t('folder_screen_smb_ip'), $selected_media_url->{smb_tree::PARAM_IP});

            if (strpos($selected_media_url->{smb_tree::PARAM_ERR}, "Permission denied") !== false) {
                $user = safe_get_value($selected_media_url, smb_tree::PARAM_USER, '');
                $password = safe_get_value($selected_media_url, smb_tree::PARAM_PASSWORD, '');
                $this->GetSMBAccessDefs($defs, $user, $password);
            } else {
                Control_Factory::add_label($defs, '', '');
                Control_Factory::add_ok_button($defs);
            }
            return Action_Factory::show_dialog($defs, TR::t('err_error_smb'));
        }

        // a folder chooser that shows the files only for orientation (backup zips, playlists of a folder) has no
        // file action: ENTER on a file does nothing, the folder is chosen by the blue key
        if (!empty($selected_media_url->{self::PARAM_CHOOSE_FILE})
            && $selected_media_url->{PARAM_EXTENSION} === $selected_media_url->{PARAM_TYPE}) {
            $post_action = User_Input_Handler_Registry::create_screen_action($selected_media_url->{PARAM_SOURCE_WINDOW_ID},
                $selected_media_url->{self::PARAM_CHOOSE_FILE},
                '',
                array(self::PARAM_SELECTED_DATA => $selected_media_url->get_media_url_string()));

            return Action_Factory::replace_path(MediaURL::decode($user_input->parent_media_url)->{PARAM_WINDOW_COUNTER}, null, $post_action);
        }

        return null;
    }

    /**
     * Opens the firmware chooser with the network folders over this screen (Android TV with smbclient). The
     * chosen file or folder goes to the caller as from this screen, canceling it returns to this screen.
     *
     * @param object $user_input
     * @return array
     */
    protected function open_network_chooser($user_input)
    {
        hd_debug_print(null, true);

        $parent_url = MediaURL::decode($user_input->parent_media_url);
        $data = $parent_url->duplicate();
        // the image library is not in the firmware chooser: without the flag the chooser is opened
        unset($data->{self::PARAM_ALLOW_IMAGE_LIB}, $data->{PARAM_FILEPATH}, $data->{PARAM_CAPTION}, $data->{PARAM_TYPE});
        $data->{self::PARAM_CLOSE_COUNT} = (int)$parent_url->{PARAM_WINDOW_COUNTER};

        $title = empty($data->{self::PARAM_CHOOSE_FOLDER}) ? TR::t('select_file') : TR::t('select_folder');
        return self::make_chooser_action($data->get_media_url_string(), $title);
    }

    /**
     * @param array &$defs
     * @param string $user
     * @param string $password
     * @return void
     */
    protected function GetSMBAccessDefs(&$defs, $user, $password)
    {
        hd_debug_print(null, true);

        Control_Factory::add_text_field($defs, $this, self::PARAM_NEW_USER,
            TR::t('folder_screen_user'), $user, false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH
        );

        Control_Factory::add_text_field($defs, $this, self::PARAM_NEW_PASSWORD,
            TR::t('folder_screen_password'), $password, false, false, false, true, Control_Factory::DLG_CONTROLS_WIDTH
        );

        Control_Factory::add_custom_close_dialog_and_apply_button($defs, self::ACTION_NEW_SMB_DATA, TR::t('ok'), Control_Factory::DLG_BUTTON_WIDTH,
            User_Input_Handler_Registry::create_action($this, self::ACTION_NEW_SMB_DATA)
        );

        Control_Factory::add_close_dialog_button($defs, TR::t('apply'));
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function do_select_folder($user_input)
    {
        hd_debug_print(null, true);

        $selected_url = MediaURL::decode(safe_get_value($user_input, 'selected_media_url', ''));
        $parent_url = MediaURL::decode($user_input->parent_media_url);

        if (safe_get_value($selected_url, PARAM_TYPE) === self::SELECTED_TYPE_FOLDER) {
            $url = $selected_url;
        } else if (safe_get_value($parent_url, PARAM_FILEPATH)) {
            // a file is focused (its type is the extension pattern) or the folder is empty (the placeholder item
            // has no media url): the folder that is open is chosen
            $url = $parent_url;
        } else {
            return null;
        }

        $post_action = null;
        if ($url->{self::PARAM_CHOOSE_FOLDER} !== false) {
            $post_action = User_Input_Handler_Registry::create_screen_action(
                $url->{PARAM_SOURCE_WINDOW_ID},
                $url->{self::PARAM_CHOOSE_FOLDER},
                '',
                array(self::PARAM_SELECTED_DATA => $url->get_media_url_string()));
        }

        return Action_Factory::replace_path($parent_url->{PARAM_WINDOW_COUNTER}, null, $post_action);
    }

    /**
     * @param object $user_input
     * @return array|null
     */
    protected function do_reset_action($user_input)
    {
        hd_debug_print(null, true);

        $parent_url = MediaURL::decode($user_input->parent_media_url);
        $selected_url = MediaURL::decode($user_input->selected_media_url);

        $url = isset($selected_url->{PARAM_FILEPATH}) ? $selected_url : $parent_url;

        $post_action = User_Input_Handler_Registry::create_screen_action($url->{PARAM_SOURCE_WINDOW_ID},
            $selected_url->{self::PARAM_RESET_ACTION},
            '',
            array(self::PARAM_SELECTED_DATA => $url->get_media_url_string()));

        return Action_Factory::replace_path($parent_url->{PARAM_WINDOW_COUNTER}, null, $post_action);
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function do_reload_folder($user_input, $plugin_cookies)
    {
        hd_debug_print(null, true);

        array_map('unlink', glob(get_temp_path('*.zip')));
        delete_directory($this->imagelib_cache_path);
        create_path($this->imagelib_cache_path);

        clearstatcache();

        return Action_Factory::invalidate_all_folders($plugin_cookies, array($user_input->parent_media_url));
    }

    /**
     * @return array
     */
    protected function do_get_folder_name_dlg()
    {
        hd_debug_print(null, true);

        $defs = array();
        Control_Factory::add_text_field($defs,
            $this, self::ACTION_CREATE_FOLDER,
            '', '', false, false, true, true,
            Control_Factory::DLG_MAX_CONTROLS_WIDTH, false, true
        );
        Control_Factory::add_vgap($defs, 500);
        return Action_Factory::show_dialog($defs, TR::t('folder_screen_choose_name'));
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function do_mkdir($user_input)
    {
        hd_debug_print(null, true);

        $parent_url = MediaURL::decode($user_input->parent_media_url);

        if (!create_path($parent_url->{PARAM_FILEPATH} . '/' . $user_input->{self::ACTION_CREATE_FOLDER})) {
            return Action_Factory::show_title_dialog(TR::t('error'), TR::t('err_cant_create_folder'));
        }
        return Action_Factory::invalidate_folders(array($user_input->parent_media_url));
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function do_open_folder($user_input)
    {
        $storage_pattern = "|^" . self::STORAGE_MOUNT_PATH . "/|";
        $smb_pattern = "|^" . self::SMB_MOUNT_PATH . "/\d|";

        hd_debug_print(null, true);
        $parent_url = MediaURL::decode($user_input->parent_media_url);
        $path = $parent_url->{PARAM_FILEPATH};
        hd_debug_print("open_folder: $path");
        if (preg_match($storage_pattern, $path)) {
            $path = preg_replace($storage_pattern, 'storage_name://', $path);
        } else if (!empty($parent_url->{smb_tree::PARAM_IP})) {
            if (preg_match('|^' . self::SMB_MOUNT_PATH . '/|', $path)) {
                if (!empty($parent_url->{smb_tree::PARAM_USER}) && !empty($parent_url->{smb_tree::PARAM_PASSWORD})) {
                    $smb_path = preg_replace($smb_pattern, str_replace('//', '', $parent_url->{smb_tree::PARAM_IP}), $path);
                    $path = "smb://" . $parent_url->{smb_tree::PARAM_USER} . ':' . $parent_url->{smb_tree::PARAM_PASSWORD} . "@$smb_path";
                } else {
                    $path = "smb:" . preg_replace($smb_pattern, $parent_url->{smb_tree::PARAM_IP}, $path);
                }
            } else if (!empty($parent_url->{smb_tree::PARAM_PROTOCOL}) && preg_match('|^' . self::NFS_MOUNT_PATH . '/|', $path)) {
                $prot = ($parent_url->{smb_tree::PARAM_PROTOCOL} === smb_tree::PROTOCOL_TCP) ? 'nfs-tcp://' : 'nfs-udp://';
                $path = $prot . preg_replace('|^' . self::NFS_MOUNT_PATH . '/\d|', $parent_url->{smb_tree::PARAM_IP} . ':/', $path);
            }
        }

        $url = 'embedded_app://{name=file_browser}{url=' . $path . '}{caption=File Browser}';
        hd_debug_print("do_open_folder launch url: $url", true);
        return Action_Factory::launch_media_url($url);
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function do_new_smb_data($user_input)
    {
        hd_debug_print(null, true);

        $selected_url = MediaURL::decode($user_input->selected_media_url);

        $ip_path = $selected_url->{smb_tree::PARAM_IP};
        $new_ip_smb[$ip_path][smb_tree::PARAM_FOLDERNAME] = $selected_url->{PARAM_CAPTION};
        $new_ip_smb[$ip_path][smb_tree::PARAM_USER] = $user_input->{self::PARAM_NEW_USER};
        $new_ip_smb[$ip_path][smb_tree::PARAM_PASSWORD] = $user_input->{self::PARAM_NEW_PASSWORD};
        $q = smb_tree::get_mount_smb($new_ip_smb);
        // get_mount_smb() keys a failed mount by its folder name, that is the caption of the item
        $key = 'err_' . $selected_url->{PARAM_CAPTION};
        if (isset($q[$key])) {
            $defs = $this->do_get_mount_smb_err_defs($q[$key][smb_tree::PARAM_ERR],
                $selected_url->{PARAM_CAPTION},
                $ip_path,
                $user_input->{self::PARAM_NEW_USER},
                $user_input->{self::PARAM_NEW_PASSWORD});
            return Action_Factory::show_dialog($defs, TR::t('err_error_smb'));
        }

        $selected_url->{PARAM_FILEPATH} = key($q);
        $selected_url->{smb_tree::PARAM_USER} = $user_input->{self::PARAM_NEW_USER};
        $selected_url->{smb_tree::PARAM_PASSWORD} = $user_input->{self::PARAM_NEW_PASSWORD};
        $selected_url->{smb_tree::PARAM_PROTOCOL} = false;
        $selected_url->{smb_tree::PARAM_ERR} = false;

        return Action_Factory::open_folder($selected_url->get_media_url_string(), $selected_url->{PARAM_CAPTION});
    }

    /**
     * @param string $err
     * @param string $caption
     * @param string $ip_path
     * @param string $user
     * @param string $password
     * @return array
     */
    protected function do_get_mount_smb_err_defs($err, $caption, $ip_path, $user, $password)
    {
        hd_debug_print(null, true);

        $defs = array();
        Control_Factory::add_multiline_label($defs, TR::t('err_mount'), $err, 4);
        Control_Factory::add_label($defs, TR::t('folder_screen_smb'), $caption);
        Control_Factory::add_label($defs, TR::t('folder_screen_smb_ip'), $ip_path);
        if (strpos($err, "Permission denied") !== false) {
            $this->GetSMBAccessDefs($defs, $user, $password);
        } else {
            Control_Factory::add_label($defs, '', '');
            Control_Factory::add_ok_button($defs);
        }
        return $defs;
    }

    /**
     * @return array
     */
    protected function do_smb_setup()
    {
        hd_debug_print(null, true);

        $attrs['dialog_params'] = array('frame_style' => DIALOG_FRAME_STYLE_GLASS);
        $smb_view = $this->plugin->get_parameter(PARAM_SMB_SETUP, 1);

        $smb_view_ops[1] = TR::t('folder_screen_net_folders');
        $smb_view_ops[2] = TR::t('folder_screen_net_folders_smb');
        $smb_view_ops[3] = TR::t('folder_screen_search_smb');

        $defs = array();
        Control_Factory::add_combobox($defs, $this, 'smb_view', TR::t('folder_screen_show'), $smb_view, $smb_view_ops);

        Control_Factory::add_custom_close_dialog_and_apply_button($defs, '_do_save_smb_setup', TR::t('apply'),
            Control_Factory::DLG_BUTTON_WIDTH, User_Input_Handler_Registry::create_action($this, self::ACTION_SAVE_SMB_SETUP));

        return Action_Factory::show_dialog($defs, TR::t('folder_screen_search_smb_setup'),
            Action_Factory::DEF_DLG_WIDTH, true, $attrs);
    }

    /**
     * @param object $user_input
     * @return array
     */
    protected function do_save_smb_setup($user_input)
    {
        hd_debug_print(null, true);

        $smb_view_ops = array();
        $smb_view = 1;
        $smb_view_ops[1] = TR::load('folder_screen_net_folders');
        $smb_view_ops[2] = TR::load('folder_screen_net_folders_smb');
        $smb_view_ops[3] = TR::load('folder_screen_search_smb');
        if (isset($user_input->smb_view)) {
            $smb_view = $user_input->smb_view;
            $this->plugin->set_parameter(PARAM_SMB_SETUP, $user_input->smb_view);
        }

        return Action_Factory::show_title_dialog(TR::t('information'), TR::t('folder_screen_used__1', $smb_view_ops[$smb_view]));
    }
}
