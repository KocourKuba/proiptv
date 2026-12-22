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

////////////////////////////////////////////////////////////////////////////////

require_once "screens_tv/starnet_tv_rows_screen.php";

require_once 'lib/dune_stb_api.php';
require_once "lib/epfs/config.php";
require_once "lib/epfs/rows_json_writer.php";
require_once "lib/epfs/dummy_epfs_screen.php";

////////////////////////////////////////////////////////////////////////////////

class Starnet_Epfs_Handler
{
    const EPFS_PATH = '/flashdata/plugins_epfs/';
    // the top menu strip of the shell in the TV section: no items, see write_rows_menu_config()
    const VOD_MENU_CONFIG = 'rows_menu_config.json';
    // the top menu of the shell: the copy in config replaces the firmware one, other plugins add their items there too
    const SHELL_MENU_CONFIG = '/config/rows_menu_config.json';
    const FW_MENU_CONFIG = '/firmware/config/rows_menu_config.json';
    // the "Media libraries" item of the top menu is a group named <plugin>_vod, the shell takes its sub items from
    // EPFS_PATH/rows_menu_config_<plugin>_vod.json
    const VOD_TOPMENU_SUFFIX = '_vod';
    // the empty marker files of the earlier versions next to the media library epfs, only removed now
    const VOD_EPF_STUB_SUFFIX = '.stub';
    // the media library epfs (hint stubs) opened by their timer or ENTER in this plugin process
    const VOD_EPF_OPENED = 'vod_epf_opened';
    // the saved catalogs shown by the strip, rebuilt by the next update of the strip, see queue_vod_epf_refresh()
    const VOD_EPF_REFRESH = 'vod_epf_refresh';
    // the fingerprint of the pane the saved catalogs have, see relayout_saved_vod_epfs()
    const EPFS_WARMED_UP = 'epfs_warmed_up';

    /**
     * @var string
     */
    public static $epf_id;

    /**
     * @var bool
     */
    public static $enabled;

    /**
     * @var string
     */
    protected static $dir_path;

    /**
     * @var string
     */
    protected static $no_internet_epfs;

    /**
     * @var Starnet_Tv_Rows_Screen
     */
    protected static $tv_rows_screen;

    /**
     * @var Dummy_Epfs_Screen
     */
    protected static $dummy_epfs_screen;

    /**
     * @var bool
     */
    protected static $no_internet_epfs_created = false;

    /**
     * Playlists whose media library epfs has been built (or tried) by this plugin process, see queue_vod_epf_refresh()
     *
     * @var array playlist id => true
     */
    protected static $vod_epf_built = array();


    /**
     * @var Default_Dune_Plugin
     */
    protected static $plugin;

    ////////////////////////////////////////////////////////////////////////////

    /**
     * @param Default_Dune_Plugin $plugin
     * @param object $plugin_cookies
     * @return void
     */
    public static function init(Default_Dune_Plugin $plugin, $plugin_cookies)
    {
        $newui_support = is_rows_api_supported();
        $newui_enabled = get_cookie_bool_param($plugin_cookies, PARAM_COOKIE_ENABLE_NEWUI);
        self::$enabled = $newui_support && $newui_enabled;
        self::$plugin = $plugin;
        self::$epf_id = HD::get_manifest_info_value('app_name');
        self::$no_internet_epfs = self::$epf_id . '.no_internet';
        self::$dir_path = getenv('FS_PREFIX') . self::EPFS_PATH . self::$epf_id;

        // Setup all variables before exit
        if (!self::$enabled) {
            return;
        }

        self::$tv_rows_screen = new Starnet_Tv_Rows_Screen($plugin);

        $plugin->create_screen(self::$tv_rows_screen);

        self::$dummy_epfs_screen = new Dummy_Epfs_Screen($plugin);
        $plugin->create_screen(self::$dummy_epfs_screen);
    }

    /**
     * @param object $plugin_cookies
     * @param bool $with_vod rebuild the media libraries strip and their epfs too, see update_vod_epfs()
     * @return array|null
     */
    public static function update_epfs_file(&$plugin_cookies, $with_vod = false)
    {
        if (!self::$enabled) {
            return null;
        }

        hd_debug_print(null, true);

        self::ensure_no_internet_epfs_created($plugin_cookies);

        // the pane is built from the TV playlist. A screen that did not load it - the setup of the plugin,
        // the list of the media libraries - would write the empty pane over the real one. A playlist that failed
        // to load gets the empty pane: the file may have been removed and the TV section must still have its pane
        if (self::$plugin === null
            || (!self::$plugin->is_channels_loaded() && !self::$plugin->is_channels_load_failed())) {
            hd_debug_print('channels are not loaded, the epfs file is not rebuilt', true);
            return null;
        }

        if (!self::write_epfs_view_streamed(self::$epf_id, $plugin_cookies)) {
            // nothing to stream, or the pane turned out to be the empty one
            self::write_epfs_view(self::$epf_id, self::$tv_rows_screen->get_folder_view_for_epf($plugin_cookies));
        }

        // the strip is updated on the plugin update, not on every channel start: every media library epfs
        // is built from the VOD of its playlist
        if ($with_vod) {
            self::update_vod_epfs($plugin_cookies);
        }

        return Action_Factory::status(0);
    }

    /**
     * Media libraries of the "Media libraries" top menu item and one epfs file per media library.
     * The sub items of the item are drawn by the shell (see write_vod_topmenu()), every one shows the epfs of its
     * media library. The pane of a media library epfs is the catalog of the playlist itself. Only the catalog of the active
     * playlist is built here: the providers of the other libraries are not asked on every start of the shell. Every
     * other library keeps its file - the catalog saved when it was opened from its hint (see store_vod_epf_catalog())
     * or the hint stub. A library whose provider did not answer keeps the previous file, a new one gets the stub
     *
     * @param object $plugin_cookies
     * @return void
     */
    private static function update_vod_epfs(&$plugin_cookies)
    {
        hd_debug_print(null, true);

        if (!self::is_vod_strip_supported()) {
            self::remove_vod_strip();
            return;
        }

        self::$plugin->init_plugin();
        $own_id = self::$plugin->get_active_playlist_id();
        if (!is_null($own_id) && in_array($own_id, self::get_vod_epf_libraries(), true)
            && !self::store_vod_epf_catalog($own_id, $plugin_cookies)) {
            hd_debug_print("the catalog of $own_id is not available, its epfs is kept", true);
        }

        // the saved catalogs shown by the strip since the last update
        $libraries = self::get_vod_epf_libraries();
        foreach (self::take_vod_epf_refresh() as $playlist_id) {
            if (isset(self::$vod_epf_built[$playlist_id]) || !in_array($playlist_id, $libraries, true)) continue;

            hd_debug_print("refresh the saved catalog of the media library $playlist_id", true);
            if (!self::store_vod_epf_catalog($playlist_id, $plugin_cookies)) {
                hd_debug_print("the catalog of $playlist_id is not available, its epfs is kept", true);
            }
        }

        // the other saved catalogs get the pane of the current code, the returned plugin_refresh_entry_points
        // makes the shell read them
        self::relayout_saved_vod_epfs($libraries);

        // the strip, the hint stub of every library without its catalog, the removal of the libraries that left it
        self::update_vod_strip($plugin_cookies);
    }

    /**
     * Builds the catalog of the media library and saves it as its epfs. The shell reads the file on its start or when
     * the plugin asks it to read the epfs files again (Action_Factory::reread_all_epfs()). A provider that did not
     * answer keeps the previous file
     *
     * @param string $playlist_id
     * @param object $plugin_cookies
     * @return bool true when the catalog is built
     */
    public static function store_vod_epf_catalog($playlist_id, &$plugin_cookies)
    {
        if (!self::is_vod_strip_supported() || self::$plugin === null) {
            return false;
        }

        self::$vod_epf_built[$playlist_id] = true;
        try {
            $view = self::make_vod_epf_library_view($playlist_id, $plugin_cookies);
        } catch (Exception $ex) {
            print_backtrace_exception($ex);
            $view = null;
        }

        if ($view === null) {
            return false;
        }

        // the file is rewritten only when the catalog has changed, see write_epfs_view()
        self::write_epfs_view(Default_Dune_Plugin::make_vod_epf_id($playlist_id), $view);
        return true;
    }

    /**
     * The view of the catalogs is switched (the red key): every saved catalog gets the pane of the new view, the hint
     * stubs are kept. Only the files are rewritten, the shell has to read them again
     *
     * @param Starnet_Vod_Catalog_Screen $screen
     * @return bool true when a catalog file has been rewritten
     */
    public static function switch_vod_epf_views($screen)
    {
        if (!self::is_vod_strip_supported()) {
            return false;
        }

        $changed = false;
        $files = glob(self::$dir_path . '/' . Default_Dune_Plugin::VOD_EPF_PREFIX . '*.json');
        foreach (is_array($files) ? $files : array() as $path) {
            if (self::is_vod_epf_stub_file($path)) continue;

            $view = json_decode((string)@file_get_contents($path), true);
            $view = is_array($view) ? $screen->convert_epf_view($view) : null;
            if (is_null($view)) continue;

            self::write_epfs_view(basename($path, '.json'), $view);
            $changed = true;
        }

        hd_debug_print('the saved catalogs are switched to the ' . ($changed ? 'new view' : 'new view: nothing to switch'), true);
        self::write_epfs_warmed_up($screen->get_epf_pane_signature());
        return $changed;
    }

    /**
     * The saved catalogs keep the pane they were built with: a new version of the code with another geometry of the
     * pane would be shown only after a reboot. The marker in the temp folder (removed by a reboot) holds the
     * fingerprint of the pane the saved catalogs have; when it is missing or differs, every saved catalog gets the
     * current pane (switch_vod_epf_views(), no provider is asked)
     *
     * @param string[] $libraries media libraries of the strip, one of them gives the catalog screen when it is not created yet
     * @return void
     */
    private static function relayout_saved_vod_epfs($libraries)
    {
        $registry = User_Input_Handler_Registry::get_instance();
        $screen = $registry->get_registered_handler(Starnet_Vod_Catalog_Screen::ID);
        // the catalog screen is created with a VOD context, selecting it asks no provider
        foreach ($libraries as $playlist_id) {
            if ($screen instanceof Starnet_Vod_Catalog_Screen) break;

            if (self::$plugin->select_vod_playlist($playlist_id)) {
                $screen = $registry->get_registered_handler(Starnet_Vod_Catalog_Screen::ID);
            }
        }

        if (!$screen instanceof Starnet_Vod_Catalog_Screen) {
            hd_debug_print('no catalog screen, the saved catalogs are not checked', true);
            return;
        }

        $signature = $screen->get_epf_pane_signature();
        $path = get_temp_path(self::EPFS_WARMED_UP);
        if (is_file($path) && file_get_contents($path) === $signature) {
            hd_debug_print('the saved catalogs have the current pane', true);
            return;
        }

        hd_debug_print('the pane of the saved catalogs is not known or has changed, they are laid out again', true);
        self::switch_vod_epf_views($screen);
    }

    /**
     * After the plugin is installed or updated the shell sends only install/update: the update_action of the epfs
     * is not called and the shell keeps the epfs of the previous version (DUNE8K r25 2026-12-11). The flag makes the
     * shell call update_epfs within ~1 s (the saved catalogs get the pane of the new code, see
     * relayout_saved_vod_epfs()). The shell takes it only for the plugin of the TV section; the flag must hold a
     * time, an empty file is not taken
     *
     * @return void
     */
    public static function request_epfs_update()
    {
        if (!self::$enabled || self::$plugin === null || self::get_current_epfs_plugin() !== get_plugin_name()) {
            return;
        }

        // without a playlist update_epfs only shows the playlist load error over the screen of the plugin
        self::$plugin->init_plugin();
        if (self::$plugin->get_all_playlists_count() === 0) {
            hd_debug_print('no playlists, update_epfs is not asked', true);
            return;
        }

        hd_debug_print('ask the shell for update_epfs', true);
        if (file_put_contents(get_temp_path(Epg_Manager_Xmltv::EPFS_UPDATE_FLAG), time() + 1) === false) {
            hd_debug_print('failed to write ' . Epg_Manager_Xmltv::EPFS_UPDATE_FLAG);
        }
    }

    /**
     * @param string $signature
     * @return void
     */
    private static function write_epfs_warmed_up($signature)
    {
        if (file_put_contents(get_temp_path(self::EPFS_WARMED_UP), $signature) === false) {
            hd_debug_print('failed to write the epfs warmed up marker', true);
        }
    }

    /**
     * The saved catalog of a media library is shown by the strip: it is queued to be built again by the next update
     * of the strip (update_epfs with the media libraries, the start of the shell), so the next reading of the epfs
     * files shows the fresh categories and the first row. It is not built here: the shell waits for the reply of
     * the info request, the provider would hold the pane up to its timeouts. The catalog built in this process
     * already (the active playlist at the start, a library opened from its hint) is not queued
     *
     * @param string $playlist_id
     * @return void
     */
    public static function queue_vod_epf_refresh($playlist_id)
    {
        if (empty($playlist_id) || isset(self::$vod_epf_built[$playlist_id])) {
            return;
        }

        $playlist_id = (string)$playlist_id;
        $queued = self::read_vod_epf_refresh();
        if (in_array($playlist_id, $queued, true)) {
            return;
        }

        hd_debug_print("the saved catalog of the media library $playlist_id is queued for the refresh", true);
        $queued[] = $playlist_id;
        if (file_put_contents(get_temp_path(self::VOD_EPF_REFRESH), json_encode($queued)) === false) {
            hd_debug_print('failed to write the media library refresh queue', true);
        }
    }

    /**
     * @return string[] the queued playlist ids, the queue is emptied
     */
    private static function take_vod_epf_refresh()
    {
        $queued = self::read_vod_epf_refresh();
        safe_unlink(get_temp_path(self::VOD_EPF_REFRESH));
        return $queued;
    }

    /**
     * @return string[]
     */
    private static function read_vod_epf_refresh()
    {
        $path = get_temp_path(self::VOD_EPF_REFRESH);
        $queued = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        return is_array($queued) ? $queued : array();
    }

    /**
     * A strip rebuilt now: the shell is asked to read it (plugin_update_rows_menu) after the post action. A reading
     * of the strip close to a deep refresh of the main screen (the ANGLE key) aborts the r25 shell: the EPG indexer
     * does not send IR keys anymore, see Epg_Manager_Xmltv::notify_indexing_done()
     *
     * @param object $plugin_cookies
     * @param array|null $post_action
     * @return array|null
     */
    public static function take_vod_strip_reload_action(&$plugin_cookies, $post_action = null)
    {
        if (!self::update_vod_strip($plugin_cookies) || !is_r25_or_higher()) {
            return $post_action;
        }

        hd_debug_print('the shell reads the strip of the media libraries again', true);
        return Action_Factory::update_rows_menu($post_action);
    }

    /**
     * Only the strip of the media libraries, after a change of their settings: the strip itself, the hint stub for
     * a library that has no epfs yet and the removal of the epfs of the libraries that left the strip. No provider
     * is asked: the catalog of the active playlist is built by the next update_epfs (the start of the shell), the
     * others when they are opened from their hint (see store_vod_epf_catalog()). The shell reads the strip and the
     * strip again when it is asked to (plugin_update_rows_menu, see Action_Factory::invalidate_epfs_folders()), the
     * epfs files by plugin_update_epf_mapping or plugin_refresh_entry_points
     *
     * @param object $plugin_cookies
     * @return bool true when the strip or the set of the media library epfs has changed
     */
    public static function update_vod_strip(&$plugin_cookies)
    {
        if (!self::$enabled || self::$plugin === null) {
            return false;
        }

        if (!is_r25_or_higher()) {
            return self::remove_vod_strip();
        }

        hd_debug_print(null, true);

        self::$plugin->init_plugin();
        $libraries = self::get_vod_epf_libraries();
        $changed = self::write_rows_menu_config();
        // the top menu item only when it is turned on in the NewUI settings, the epfs of the libraries are kept
        $show_item = self::$plugin->get_bool_parameter(PARAM_VOD_TOPMENU_LIBRARIES);
        $changed = self::write_vod_topmenu($show_item ? $libraries : array()) || $changed;

        foreach ($libraries as $playlist_id) {
            $epf_id = Default_Dune_Plugin::make_vod_epf_id($playlist_id);
            $path = self::get_epfs_path($epf_id);
            $exists = is_file($path);
            // a saved catalog is kept; a stub is written again to keep it in the current form
            if ($exists && !self::is_vod_epf_stub_file($path)) continue;

            $view = self::make_vod_epf_stub($playlist_id);
            if ($view !== null) {
                self::write_epfs_view($epf_id, $view);
                $changed = $changed || !$exists;
            }
        }

        return self::remove_stale_vod_epfs($libraries) || $changed;
    }


    /**
     * The epfs file of a media library that holds the hint stub rather than the catalog: only the stub asks the
     * media libraries screen to open the catalog
     *
     * @param string $path
     * @return bool
     */
    public static function is_vod_epf_stub_file($path)
    {
        $content = @file_get_contents($path);
        return $content !== false && strpos($content, Starnet_Vod_Libraries_Screen::ACTION_LOAD_EPF_LIBRARY) !== false;
    }

    /**
     * Pane of the media library epfs: the catalog of the playlist as the catalog screen builds it, all rows are stubs
     * of movies and the action map of the catalog
     *
     * @param string $playlist_id
     * @param object $plugin_cookies
     * @return array|null null when the catalog of the playlist is not available
     */
    private static function make_vod_epf_library_view($playlist_id, &$plugin_cookies)
    {
        $plugin = self::$plugin;
        $selected = $plugin->select_vod_playlist($playlist_id);
        $fetched = $selected && $plugin->vod->fetchVodCategories();

        // the catalog screen is created with the VOD context: it exists only after the playlist is selected
        $screen = $fetched ? User_Input_Handler_Registry::get_instance()->get_registered_handler(Starnet_Vod_Catalog_Screen::ID) : null;
        $view = null;
        if (!is_null($screen)) {
            $view = $screen->get_folder_view_v2(
                MediaURL::decode(Starnet_Vod_Category_List_Screen::make_group_media_url_str(VOD_GROUP_ID)),
                null, $plugin_cookies);
        }

        // the epf pane keeps the rows of the catalog, not its timer: the timer is counted by the process that
        // builds the pane, and its invalidation of the pane crashes the shell
        if (!is_null($view)) {
            $view[PluginFolderView::data][PluginRowsFolderView::timer] = null;
            $view[PluginFolderView::data][PluginRowsFolderView::sel_state] = null;
        }

        hd_debug_print("media library pane of $playlist_id: " . (is_null($view) ? 'failed' : 'built'), true);
        return $view;
    }

    /**
     * The media library epfs opened by this plugin process: the timer opens the catalog once, so the return from
     * the catalog (BACK) keeps the hint. The plugin process is one per shell session and the temp folder survives
     * restarts, so the marker of another process is the marker of another boot: a library opened before a restart
     * is loaded by the timer again
     *
     * @param string $epf_id
     * @return bool
     */
    public static function is_vod_epf_opened($epf_id)
    {
        return in_array($epf_id, self::get_vod_epf_opened(), true);
    }

    /**
     * @param string $epf_id
     * @return void
     */
    public static function mark_vod_epf_opened($epf_id)
    {
        $opened = self::get_vod_epf_opened();
        if (in_array($epf_id, $opened, true)) {
            return;
        }

        $opened[] = $epf_id;
        $res = file_put_contents(get_temp_path(self::VOD_EPF_OPENED), json_encode(array(
            'session' => self::get_session_key(),
            'ids' => $opened,
        )));
        if ($res === false) {
            hd_debug_print('failed to write the opened media library epfs marker', true);
        }
    }

    /**
     * @return void
     */
    public static function clear_vod_epf_opened()
    {
        hd_debug_print(null, true);
        safe_unlink(get_temp_path(self::VOD_EPF_OPENED));
    }

    /**
     * Media library epfs opened by this plugin process. The session key tells the current shell session: a marker
     * of another process or of the old plain-list format is dropped
     *
     * @return string[]
     */
    private static function get_vod_epf_opened()
    {
        $path = get_temp_path(self::VOD_EPF_OPENED);
        if (!is_file($path)) {
            return array();
        }

        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data) || !isset($data['session'], $data['ids'])
            || $data['session'] !== self::get_session_key() || !is_array($data['ids'])) {
            return array();
        }

        return $data['ids'];
    }

    /**
     * Key of the plugin process: the marker survives a reboot and the pid alone is reused by the OS, so the process
     * start time (the 22nd field of /proc/self/stat, the pair the kernel uses for uniqueness) tells every new
     * process from the previous one
     *
     * @return string
     */
    private static function get_session_key()
    {
        $start = '';
        $stat = @file_get_contents('/proc/self/stat');
        if ($stat !== false) {
            // the command name in parentheses can contain spaces, the fields after it are plain
            $parts = explode(' ', substr($stat, strrpos($stat, ')') + 2));
            if (isset($parts[19])) {
                $start = $parts[19];
            }
        }

        return getmypid() . ':' . $start;
    }

    /**
     * The epfs of a media library until it is loaded: the centered message. The shell runs its timer, the catalog
     * is opened automatically; ENTER opens it at once
     *
     * @param string $playlist_id
     * @return array|null
     */
    private static function make_vod_epf_stub($playlist_id)
    {
        $epf_id = Default_Dune_Plugin::make_vod_epf_id($playlist_id);

        // the shell does not send the folder of the epfs with the timer event, and the loading dialog has no
        // folder at all: every action carries the id of its epfs in the params
        $epf_params = array(Starnet_Vod_Libraries_Screen::PARAM_VOD_EPF_ID => $epf_id);
        $open = User_Input_Handler_Registry::create_screen_action(
            Starnet_Vod_Libraries_Screen::ID, Starnet_Vod_Libraries_Screen::ACTION_OPEN_EPF_LIBRARY, null, $epf_params);
        $load = User_Input_Handler_Registry::create_screen_action(
            Starnet_Vod_Libraries_Screen::ID, Starnet_Vod_Libraries_Screen::ACTION_LOAD_EPF_LIBRARY, null, $epf_params);
        $info = User_Input_Handler_Registry::create_screen_action(
            Starnet_Vod_Libraries_Screen::ID, GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE, null, $epf_params);
        if (empty($open) || empty($load) || empty($info)) {
            hd_debug_print('the media libraries screen is not registered', true);
            return null;
        }

        // the shell sends ENTER to the folder only when a row of the pane has the focus, so the hint is the caption
        // of a focusable item with an invisible icon. The item is padded to put the caption in the middle of the
        // screen, the size is the same as the firmware hints use
        $hint = TR::load('vod_library_not_loaded');
        $items = array(Rows_Factory::add_regular_item('load', 'plugin_file://img/empty.png', $hint));
        $template = Rows_Factory::regular_row_template('hint', '', $epf_id, null, null, 100, 100);
        $hint_row = Rows_Factory::regular_row_from_template($template, 'hint_row', $items);
        $hint_row[PluginRow::data][PluginRegularRow::left_padding] = 510;
        $hint_row[PluginRow::data][PluginRegularRow::inactive_left_padding] = 510;

        $rows = array(
            Rows_Factory::vgap_row(100, 100),
            $hint_row,
        );

        $pane = Rows_Factory::pane($rows, null,
            Rows_Factory::focus(GCOMP_FOCUS_DEFAULT_CUT_IMAGE, GCOMP_FOCUS_DEFAULT_RECT),
            null, false, true, -1, 'load', 'hint_row', 1.0, 0.0, -0.5, 50);
        Rows_Factory::pane_set_geometry($pane, 1920, 1080, 0, 0, 600, 0, 950, 560, 100, 40, 0, 0);

        $def_params = Rows_Factory::variable_params(900, 100, 0, 0, 0, 0, 10, '#808080FF', 48);
        $sel_params = Rows_Factory::variable_params(900, 100, 0, 0, 0, 0, 10, '#FFFFE0FF', 48);
        Rows_Factory::set_item_params_template($pane, 'hint',
            Rows_Factory::item_params($def_params, $sel_params, null, null, null, 1));

        return array(
            PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
            PluginFolderView::multiple_views_supported => false,
            PluginFolderView::folder_type => null,
            PluginFolderView::archive => null,
            PluginFolderView::data => array(
                PluginRowsFolderView::pane => $pane,
                PluginRowsFolderView::actions => array(
                    GUI_EVENT_KEY_ENTER => $open,
                    GUI_EVENT_KEY_PLAY => $open,
                    GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE => $info,
                    GUI_EVENT_TIMER => $load,
                ),
                PluginRowsFolderView::timer => Action_Factory::timer(1000),
                PluginRowsFolderView::sel_state => null,
            )
        );
    }

    /**
     * Title and icon of the media library, the same as the media libraries screen shows it
     *
     * @param string $playlist_id
     * @return array PARAM_NAME, 'icon'
     */
    private static function get_vod_library_info($playlist_id)
    {
        $params = self::$plugin->get_playlist_parameters($playlist_id);
        $title = safe_get_value($params, PARAM_NAME, '');
        if (empty($title)) {
            $title = $playlist_id;
        }

        $provider = self::$plugin->get_provider($playlist_id);
        if (is_null($provider)) {
            return array(PARAM_NAME => $title, 'icon' => VOD_GROUP_ICON);
        }

        if ($title !== $provider->getName()) {
            $title .= " ({$provider->getName()})";
        }

        return array(PARAM_NAME => $title, 'icon' => $provider->getLogo());
    }

    /**
     * The strip of the media libraries in the TV section and their catalogs are r25+: the catalog is built with the
     * rows API of r25 (PLUGIN_ROW_OPT_LOADING and others are not defined on r22/r24)
     *
     * @return bool
     */
    public static function is_vod_strip_supported()
    {
        return self::$enabled && is_r25_or_higher();
    }

    /**
     * Older firmware: the strip file, the "Media libraries" top menu item and the media library epfs are removed,
     * the ones written by the versions that built them there too (r22 2026-11-30)
     *
     * @return bool true when a file has been removed
     */
    private static function remove_vod_strip()
    {
        $removed = self::write_vod_topmenu(array());
        $removed = self::remove_stale_vod_epfs(array()) || $removed;
        $config = self::$dir_path . '/' . self::VOD_MENU_CONFIG;
        if (is_file($config)) {
            hd_debug_print("remove the strip of the media libraries: $config", true);
            safe_unlink($config);
            $removed = true;
        }

        return $removed;
    }

    /**
     * Media libraries of the "Media libraries" top menu item: the own library (of the active playlist, when it has
     * VOD) first, the other shown libraries follow in the order of the show settings dialog (user's choice,
     * 2026-11-29). The option "show all media libraries" is gone with the separate item (user, 2026-12-16)
     *
     * @return string[]
     */
    private static function get_vod_epf_libraries()
    {
        $plugin = self::$plugin;
        $cfg = $plugin->get_vod_libraries_view_config();

        $libraries = array();
        $own_id = $plugin->get_active_playlist_id();
        $own_id = is_null($own_id) ? null : (string)$own_id;
        // the own library is always shown as "Media library": the ticks of the show settings choose only the
        // libraries of the other playlists (a playlist unticked there and made active lost its library)
        if (!is_null($own_id) && isset($cfg[$own_id])) {
            $libraries[] = $own_id;
        }

        foreach ($cfg as $playlist_id => $shown) {
            $playlist_id = (string)$playlist_id;
            if ($shown && $playlist_id !== $own_id) {
                $libraries[] = $playlist_id;
            }
        }

        return $libraries;
    }

    /**
     * The strip of the TV section: none, the media libraries are in their own top menu item and the TV section has
     * no sub items (user, 2026-12-16). The file is kept with no items rather than removed: a strip that appears or
     * disappears makes the shell open the TV pane again, and the next invalidation of the pane aborts the r25 shell
     * (DUNE8K 261101, 261128), an empty strip never changes
     *
     * @return bool true when the file has been rewritten
     */
    private static function write_rows_menu_config()
    {
        return self::write_file_if_changed(self::$dir_path . '/' . self::VOD_MENU_CONFIG,
            json_format_readable(array('rows_menu_items' => array())));
    }

    /**
     * A strip of text items, as low as the DUNE HD / ANDROID strip of the shell's Applications section (the
     * firmware TV item has sub_height 180 for icons with captions)
     *
     * @return array
     */
    private static function get_text_strip_params()
    {
        return array(
            'sub_height' => 100,
            'sub_small_icon_height' => 0,
            'sub_caption_with_small_icon' => false,
        );
    }

    /**
     * The "Media libraries" item of the top menu of the shell (r25): a group after the TV item in
     * config/rows_menu_config.json, its sub items - the media libraries - in EPFS_PATH/rows_menu_config_<group>.json,
     * the epfs of every library is the one of this plugin. Without a media library the item is removed.
     * The shell takes config/rows_menu_config.json instead of the firmware one; other plugins add their items to it
     * too, so only the group is added, replaced or removed and the other items are kept (user, 2026-12-16). The
     * file is formatted as the firmware one (one key per line): line based scripts of other plugins find the TV
     * item there as in the firmware file. A file left equal to the firmware one is removed
     *
     * @param string[] $libraries
     * @return bool true when a file has been changed
     */
    private static function write_vod_topmenu($libraries)
    {
        $group = self::get_vod_topmenu_group();
        $items_path = getenv('FS_PREFIX') . self::EPFS_PATH . "rows_menu_config_$group.json";

        if (empty($libraries)) {
            // the group first: an item without its file would show the sub items of its own config line
            $changed = self::update_shell_topmenu(null);
            if (is_file($items_path)) {
                hd_debug_print("remove the media libraries of the top menu: $items_path", true);
                safe_unlink($items_path);
                $changed = true;
            }
            return $changed;
        }

        $items = array();
        foreach ($libraries as $playlist_id) {
            $items[] = array(
                'type' => 'plugin',
                'name' => self::$epf_id,
                'epf_id' => Default_Dune_Plugin::make_vod_epf_id($playlist_id),
                'caption' => self::get_vod_library_caption($playlist_id),
                'left' => 50,
            );
        }

        // the sub items first: the shell reads them when it finds the group
        $changed = self::write_file_if_changed($items_path, json_format_readable(array('rows_menu_items' => $items)));

        $item = array_merge(array(
            'type' => 'group',
            'name' => $group,
            // the shell translates the key in its current language: the translations of a plugin are in its
            // dictionary as <plugin>_plugin_<key> (shell_ext_plugin_title_ep_movies of the firmware file)
            'caption_t_key' => get_plugin_name() . '_plugin_tv_rows_top_vod_libraries',
            'icon_url' => 'plugin_file://%' . self::$epf_id . '%/icons/default_logo_vod.png',
            'left' => 50,
        ), self::get_text_strip_params(), array(
            'sub_items_from_file' => true,
            // the shell requires the sub items of a group; they are used only when the file above is missing
            'sub_items' => array_slice($items, 0, 1),
        ));

        return self::update_shell_topmenu($item) || $changed;
    }

    /**
     * Removes the "Media libraries" item of the top menu and its sub items: the plugin is uninstalled, NewUI is
     * turned off. Works without init()
     *
     * @return bool true when the item has been removed
     */
    public static function remove_vod_topmenu()
    {
        $removed = self::update_shell_topmenu(null);
        if ($removed) {
            hd_debug_print('the media libraries item is removed from the top menu');
        }
        safe_unlink(getenv('FS_PREFIX') . self::EPFS_PATH . 'rows_menu_config_' . self::get_vod_topmenu_group() . '.json');
        return $removed;
    }

    /**
     * @return string
     */
    private static function get_vod_topmenu_group()
    {
        return get_plugin_name() . self::VOD_TOPMENU_SUFFIX;
    }

    /**
     * Adds, replaces or removes the group in config/rows_menu_config.json (the firmware file is the base when it is
     * missing): the group goes after the TV item of the shell (at the start of the items when there is none), the
     * other items stay as they are. The file is written formatted, as the firmware one; a file whose items do not
     * change is not touched, the file is never removed
     *
     * @param array|null $item the group, null to remove it
     * @return bool true when the file has been changed
     */
    private static function update_shell_topmenu($item)
    {
        $path = getenv('FS_PREFIX') . self::SHELL_MENU_CONFIG;
        $fw_path = getenv('FS_PREFIX') . self::FW_MENU_CONFIG;
        $exists = is_file($path);
        if (!$exists && is_null($item)) {
            return false;
        }

        $config = self::read_menu_config($exists ? $path : $fw_path);
        if ($config === null) {
            return false;
        }

        $group = self::get_vod_topmenu_group();
        $items = array();
        $tv_pos = 0;
        foreach ($config->rows_menu_items as $menu_item) {
            if (isset($menu_item->type, $menu_item->name) && $menu_item->type === 'group' && $menu_item->name === $group) {
                continue;
            }
            $items[] = $menu_item;
            // the TV item of the shell, not an item of another plugin with the same epf_id (Melange: melange/tv)
            if (isset($menu_item->name, $menu_item->epf_id) && $menu_item->name === 'shell_ext' && $menu_item->epf_id === 'tv') {
                $tv_pos = count($items);
            }
        }

        if (!is_null($item)) {
            array_splice($items, $tv_pos, 0, array((object)$item));
        }

        // the same objects in the same order: nothing to change
        if ($exists && $items === $config->rows_menu_items) {
            return false;
        }

        // the file is only rewritten, never removed: it is shared with other plugins (e.g. Melange keeps its items
        // there), even when it is left equal to the firmware one
        $config->rows_menu_items = $items;
        return self::write_file_if_changed($path, json_format_readable($config));
    }

    /**
     * Decoded into objects, not arrays: an empty object {} of another plugin's item must stay {}, not become []
     *
     * @param string $path
     * @return stdClass|null the decoded top menu, null when the file is missing or has no items
     */
    private static function read_menu_config($path)
    {
        $config = json_decode((string)@file_get_contents($path));
        if (!is_object($config) || !isset($config->rows_menu_items) || !is_array($config->rows_menu_items)) {
            hd_debug_print("the top menu of the shell is not readable: $path");
            return null;
        }

        return $config;
    }

    /**
     * Caption of a media library of another playlist in the strip: the name of its playlist, the name of the
     * library (playlist and provider) when the playlist has no name
     *
     * @param string $playlist_id
     * @return string
     */
    public static function get_vod_library_caption($playlist_id)
    {
        $caption = safe_get_value(self::$plugin->get_playlist_parameters($playlist_id), PARAM_NAME, '');
        if (empty($caption)) {
            $library = self::get_vod_library_info($playlist_id);
            $caption = $library[PARAM_NAME];
        }

        return $caption;
    }

    /**
     * Full name of a media library: the name of its playlist and its provider, as in the media libraries dialog
     *
     * @param string $playlist_id
     * @return string
     */
    public static function get_vod_library_full_name($playlist_id)
    {
        $library = self::get_vod_library_info($playlist_id);
        return $library[PARAM_NAME];
    }

    /**
     * The epfs of the media libraries that are not in the strip anymore, and the stub markers of the earlier
     * versions: the stub is told by the content of the file now, see is_vod_epf_stub_file()
     *
     * @param string[] $libraries
     * @return bool true when the epfs of a media library has been removed (the old markers are not counted)
     */
    private static function remove_stale_vod_epfs($libraries)
    {
        $removed = false;
        $valid = array();
        foreach ($libraries as $playlist_id) {
            $valid[Default_Dune_Plugin::make_vod_epf_id($playlist_id)] = true;
        }

        $stub_len = strlen(self::VOD_EPF_STUB_SUFFIX);
        foreach (glob_dir(self::$dir_path, '/^' . Default_Dune_Plugin::VOD_EPF_PREFIX . '.*\.json(\.stub)?$/') as $path) {
            $name = basename($path);
            $is_marker = substr($name, -$stub_len) === self::VOD_EPF_STUB_SUFFIX;
            if (!$is_marker && isset($valid[basename($name, '.json')])) continue;

            hd_debug_print("remove media library epfs: $path", true);
            safe_unlink($path);
            if (!$is_marker) {
                $removed = true;
            }
        }

        return $removed;
    }

    /**
     * @param string $path
     * @param string $content
     * @return bool true when the file has been rewritten
     */
    private static function write_file_if_changed($path, $content)
    {
        if (is_file($path) && md5($content) === hash_file('md5', $path)) {
            hd_debug_print("$path is up to date", true);
            return false;
        }

        $tmp_path = "$path.tmp";
        if (file_put_contents($tmp_path, $content) === false) {
            hd_debug_print("Failed to write tmp file: $tmp_path");
            return false;
        }

        // the shell can read the file at any moment: rename replaces it atomically, the file never disappears
        if (!rename($tmp_path, $path)) {
            // a file system that does not replace the destination
            safe_unlink($path);
            if (!rename($tmp_path, $path)) {
                hd_debug_print("Failed to rename $tmp_path to $path");
                safe_unlink($tmp_path);
                return false;
            }
        }

        hd_debug_print("written: $path", true);
        return true;
    }

    /**
     * Writes the rows pane straight to the epfs file, one row at a time.
     *
     * The pane for a large playlist is tens of MB of PHP arrays before
     * json_encode() makes a string of the same size again; streaming it keeps
     * only one row alive at a time. The file is compared with the existing one
     * by md5 exactly as write_epfs_view() does, except the comparison happens
     * after the temp file is written rather than before.
     *
     * @param string $epfs_id
     * @param object $plugin_cookies
     * @return bool false when the caller should fall back to the in-memory path
     */
    protected static function write_epfs_view_streamed($epfs_id, &$plugin_cookies)
    {
        $folder_view = self::$tv_rows_screen->get_streaming_folder_view($plugin_cookies);
        if ($folder_view === null) {
            return false;
        }

        $path = self::get_epfs_path($epfs_id);
        $tmp_path = "$path.tmp";

        $res = Rows_Json_Writer::write_to_file($tmp_path, $folder_view, self::$tv_rows_screen);

        if ($res === false) {
            safe_unlink($tmp_path);
            return false;
        }

        if (!$res['produced']) {
            // no category rows - the pane is the empty one, small enough to
            // build the ordinary way
            hd_debug_print('no category rows, not streamed', true);
            safe_unlink($tmp_path);
            return false;
        }

        if (is_file($path) && $res['md5'] === hash_file('md5', $path)) {
            hd_debug_print("$path is up to date", true);
            safe_unlink($tmp_path);
            return true;
        }

        // the shell can read the file at any moment: rename replaces it atomically, the file never disappears
        if (!rename($tmp_path, $path)) {
            // a file system that does not replace the destination
            safe_unlink($path);
            if (!rename($tmp_path, $path)) {
                hd_debug_print("Failed to rename $tmp_path to $path");
                safe_unlink($tmp_path);
                return false;
            }
        }

        hd_debug_print("written epf path: $path ({$res['rows']} rows)", true);

        return true;
    }

    /**
     * Writes the epfs file when the screen that asks for it has loaded the TV playlist; a screen that has not
     * (the setup of the plugin, the list of the media libraries) loads it first: these screens change what the
     * TV pane shows and their own process has no TV context.
     *
     * @param object $plugin_cookies
     * @return void
     */
    public static function refresh_epfs_file(&$plugin_cookies)
    {
        if (!self::$enabled || self::$plugin === null) {
            return;
        }

        // a playlist that has just failed to load is not downloaded again, update_epfs_file() writes the empty pane
        if (!self::$plugin->is_channels_loaded() && !self::$plugin->is_channels_load_failed()) {
            hd_debug_print('channels are not loaded, they are loaded for the epfs rebuild', true);
            self::$plugin->load_channels($plugin_cookies);
        }

        self::update_epfs_file($plugin_cookies);
    }

    /**
     * @return void
     */
    public static function clear_epfs_file()
    {
        hd_debug_print(null, true);
        safe_unlink(self::get_epfs_path(self::$epf_id));
        safe_unlink(self::get_epfs_path(self::$no_internet_epfs));

        // the strip of the TV section, the "Media libraries" top menu item and the media libraries it shows
        safe_unlink(self::$dir_path . '/' . self::VOD_MENU_CONFIG);
        self::remove_vod_topmenu();
        self::clear_vod_epf_opened();
        safe_unlink(get_temp_path(self::VOD_EPF_REFRESH));
        safe_unlink(get_temp_path(self::EPFS_WARMED_UP));
        foreach (glob_dir(self::$dir_path, '/^' . Default_Dune_Plugin::VOD_EPF_PREFIX . '.*\.json(\.stub)?$/') as $path) {
            safe_unlink($path);
        }
    }

    /**
     * @param object $plugin_cookies
     * @return void
     */
    private static function ensure_no_internet_epfs_created(&$plugin_cookies)
    {
        if (!self::$enabled) {
            return;
        }

        hd_debug_print(null, true);
        if (self::$no_internet_epfs_created) {
            return;
        }

        $first_run = false;
        if (is_file(self::first_run_path())) {
            $first_run = true;
            unlink(self::first_run_path());
            hd_debug_print('First run', true);
        }

        if ($first_run || !is_file(self::get_epfs_path(self::$no_internet_epfs))) {
            self::write_epfs_view(self::$no_internet_epfs, self::$dummy_epfs_screen->get_folder_view_for_epf(true, $plugin_cookies));
        }

        self::$no_internet_epfs_created = true;
    }

    /**
     * @param string $epf_id
     * @return string
     */
    public static function get_epfs_path($epf_id)
    {
        return self::$dir_path . "/$epf_id.json";
    }

    ////////////////////////////////////////////////////////////////////////////

    /**
     * @param string $epfs_id
     * @param array|object $folder_view
     * @return void
     */
    protected static function write_epfs_view($epfs_id, $folder_view)
    {
        hd_debug_print(null, true);

        if ($folder_view === null) {
            return;
        }

        $path = self::get_epfs_path($epfs_id);
        $tmp_path = "$path.tmp";

        $new_json = json_encode($folder_view);
        $md5 = md5($new_json);

        // Do not load existing json to memory to check equality
        if (is_file($path) && $md5 === hash_file('md5', $path)) {
            hd_debug_print("$path is up to date", true);
            return;
        }

        $res = file_put_contents($tmp_path, $new_json);
        if (false === $res) {
            hd_debug_print("Failed to write tmp file: $tmp_path");
            return;
        }

        // the shell can read the file at any moment: rename replaces it atomically, the file never disappears
        if (!rename($tmp_path, $path)) {
            // a file system that does not replace the destination
            safe_unlink($path);
            if (!rename($tmp_path, $path)) {
                hd_debug_print("Failed to rename $tmp_path to $path");
                safe_unlink($tmp_path);
                return;
            }
        }

        hd_debug_print("written epf path: $path", true);
    }

    /**
     * @return string
     */
    public static function first_run_path()
    {
        return get_temp_path('epfs_first_run');
    }

    /**
     * @return string
     */
    public static function get_current_epfs_plugin()
    {
        $config = getenv('FS_PREFIX') . self::EPFS_PATH . 'epf_mapping.txt';
        foreach (readlines($config) as $line) {
            if (strncmp($line, 'shell_ext:tv', 12) === 0) {
                return trim(substr($line, 12), ' =');
            }
        }
        return "";
    }
}
