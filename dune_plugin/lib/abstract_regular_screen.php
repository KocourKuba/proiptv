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

require_once 'abstract_screen.php';
require_once 'archive.php';

abstract class Abstract_Regular_Screen extends Abstract_Screen
{
    const ID = 'abstract_regular_screen';

    protected $view_idx_local = true;

    /**
     * views of the screen in the order they are switched, see Default_Dune_Plugin::get_screen_view()
     * @var string[]
     */
    protected $folder_view_ids = array();

    /**
     * @param string $parent_id
     * @param array $add_params
     * @return string
     */
    public static function make_callback_media_url_str($parent_id, $add_params = array())
    {
        return MediaURL::encode(safe_merge_array(
            array(PARAM_SCREEN_ID => static::ID,
                PARAM_SOURCE_WINDOW_ID => $parent_id,
                PARAM_WINDOW_COUNTER => 1),
            $add_params));
    }

    /**
     * @inheritDoc
     */
    public function get_next_folder_view(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $this->switch_to_next_folder_view();

        return $this->get_folder_view($media_url, $plugin_cookies);
    }

    /**
     * Makes the next view of the screen the current one, the last view wraps to the first
     *
     * @return void
     */
    protected function switch_to_next_folder_view()
    {
        $idx = $this->get_folder_view_index();
        $folder_views = $this->get_folder_views();
        if (++$idx >= count($folder_views)) {
            $idx = 0;
        }

        $this->save_folder_view_index($idx);
    }

    /**
     * Stored index of the current view: a playlist setting or a plugin parameter, see $view_idx_local
     *
     * @return int
     */
    protected function load_folder_view_index()
    {
        // screens of the first setup (file chooser, providers list) are shown before any playlist is loaded
        if ($this->view_idx_local && $this->plugin->is_playlist_settings_open()) {
            return $this->plugin->get_setting(static::ID . "_view_idx", 0);
        }

        return $this->plugin->get_parameter(static::ID . "_view_idx", 0);
    }

    /**
     * @param int $idx
     * @return void
     */
    protected function save_folder_view_index($idx)
    {
        if ($this->view_idx_local && $this->plugin->is_playlist_settings_open()) {
            $this->plugin->set_setting(static::ID . "_view_idx", $idx);
        } else {
            $this->plugin->set_parameter(static::ID . "_view_idx", $idx);
        }
    }

    ///////////////////////////////////////////////////////////////////////
    // Screen interface

    /**
     * @return int
     */
    protected function get_folder_view_index()
    {
        hd_debug_print(null, true);

        $idx = $this->load_folder_view_index();

        $folder_views = $this->get_folder_views();
        $cnt = count($folder_views);
        if ($idx < 0) {
            $idx = 0;
        } else if ($idx >= $cnt) {
            $idx = $cnt - 1;
        }

        return $idx;
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * @return array[]
     */
    public function get_folder_views()
    {
        hd_debug_print(null, true);

        $views = array();
        foreach ($this->folder_view_ids as $view_id) {
            $views[] = $this->plugin->get_screen_view($view_id);
        }

        return $views;
    }

    /**
     * @inheritDoc
     */
    public function get_folder_view(MediaURL $media_url, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $folder_views = $this->get_folder_views();
        $folder_view = $folder_views[$this->get_folder_view_index()];
        $folder_view[PluginRegularFolderView::actions] = $this->get_action_map($media_url, $plugin_cookies);
        $folder_view[PluginRegularFolderView::initial_range] = $this->get_folder_range($media_url, 0, $plugin_cookies);
        $folder_view[PluginRegularFolderView::timer] = $this->get_timer();
        $archive = $this->get_image_archive($media_url);
        $archive_def = is_null($archive) ? null : $archive->get_image_archive_def();

        return array(
            PluginFolderView::multiple_views_supported => (count($folder_views) > 1 ? 1 : 0),
            PluginFolderView::archive => $archive_def,
            PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_REGULAR,
            PluginFolderView::data => $folder_view,
        );
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * @param MediaURL $media_url
     * @return Archive|null
     */
    public function get_image_archive(MediaURL $media_url)
    {
        return null;
    }
}
