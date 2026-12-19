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
require_once 'lib/gcomps_factory.php';
require_once 'lib/text_width.php';
require_once 'vod_series_card_view.php';

/**
 * Card of a movie in the rows view of VOD (r25+), a gcomps screen as the card of the firmware's own catalog:
 * a black background, the poster with the menu under it on the left, the info of the movie on the right.
 * The plugin draws the selection itself, the keys change the components by change_gcomps.
 * The "episodes" item shows the list of the seasons or the series in the right panel instead of the info, the focus
 * goes there by ENTER or the right key; a season opens its series in the same panel, a series starts the playback.
 *
 * A movie with seasons or several series gets the series page instead (Vod_Series_Card_View): the info and the buttons
 * at the top, the line of the seasons and the row of the episodes under them; UP/DOWN go between the three zones.
 */
class Starnet_Vod_Movie_Card_Screen extends Abstract_Controls_Screen
{
    const ID = 'vod_movie_card';

    const ACTION_QUALITY_SELECTED = 'card_quality_selected';
    const ACTION_AUDIO_SELECTED = 'card_audio_selected';

    const MENU_WATCH = 0;
    const MENU_FAVORITE = 1;
    const MENU_EPISODES = 2;
    const MENU_SELECT = 3;
    const MENU_MAX_ITEMS = 4;
    // buttons of the series page only, not items of the menu of a movie
    const MENU_WATCHED = 10;
    const MENU_TRAILER = 11;

    const KEY_GREEN_ICON_URL = 'plugin_file://%shell_ext%/icons/green.png';
    const KEY_BLUE_ICON_URL = 'plugin_file://%shell_ext%/icons/blue.png';

    const FOCUS_MENU = 0;
    const FOCUS_LIST = 1;
    const LEVEL_SEASONS = 0;
    const LEVEL_SERIES = 1;

    const LIST_Y = 190;
    const LIST_ROW_H = 96;
    const LIST_VISIBLE = 7;
    // the poster of a season is portrait, the image of a series is usually a wide frame
    const LIST_SEASON_POSTER_W = 64;
    const LIST_SERIES_POSTER_W = 150;
    const LIST_POSTER_H = 90;
    const LIST_DESC_Y = 875;
    const LIST_DESC_LINES = 2;
    const LIST_DESC_SIZE = 30;

    const POSTER_X = 65;
    const POSTER_Y = 56;
    const POSTER_W = 290;
    const POSTER_H = 432;
    const MENU_Y = 505;
    const MENU_ITEM_H = 50;
    const MENU_TEXT_DX = 10;

    const INFO_X = 460;
    const INFO_W = 1340;
    const INFO_BOTTOM = 935;
    const INFO_LABEL_W = 270;
    const LINE_H = 50;
    const TEXT_SIZE = 34;
    const DESC_LINE_H = 49;
    const DESC_MAX_LINES = 100;
    const CAST_MAX_LINES = 3;
    const HINT_Y = 985;
    const FAVORITE_HINT_Y = 517;

    const TITLE_COLOR = '#FFFFE0FF';
    const SUBTITLE_COLOR = '#AFAFA0FF';
    const TEXT_COLOR = '#AFAFA0FF';
    const LABEL_COLOR = '#808080FF';
    const YEAR_COLOR = '#FFFF40FF';
    const SELECTION_COLOR = '#2850C0D0';
    const SELECTION_DIM_COLOR = '#2850C060';
    const LINE_COLOR = '#FFFFFF30';
    const BACKGROUND_COLOR = '#000000FF';

    const POSTER_LOADING_URL = 'plugin_file://%shell_ext%/icons/loading_movie_poster.png';
    const POSTER_FAILED_URL = 'plugin_file://%shell_ext%/icons/no_movie_poster.png';
    const SCROLL_KEYS_URL = 'plugin_file://%shell_ext%/icons/p_plus_p_minus.png';

    /**
     * Playlist and movie of the focus state below (make_state_key()), null - not set in this php process
     *
     * @var string|null
     */
    protected $state_key = null;

    /**
     * @var int
     */
    protected $menu_sel = self::MENU_WATCH;

    /**
     * First shown line of the description
     *
     * @var int
     */
    protected $desc_top = 0;

    /**
     * Lines of the description below the shown ones, it is what can be scrolled
     *
     * @var int
     */
    protected $desc_max_top = 0;

    /**
     * Where the keys go: the menu or the list in the right panel
     *
     * @var int
     */
    protected $focus = self::FOCUS_MENU;

    /**
     * What the list shows: the seasons or the series
     *
     * @var int
     */
    protected $list_level = self::LEVEL_SERIES;

    /**
     * Season of the shown series
     *
     * @var string
     */
    protected $list_season = '';

    /**
     * @var int
     */
    protected $list_sel = 0;

    /**
     * @var int
     */
    protected $list_top = 0;

    /**
     * Selected season, the list of the seasons returns to it
     *
     * @var int
     */
    protected $season_sel = 0;

    /**
     * Series page: where the focus is, Vod_Series_Card_View::ZONE_*
     *
     * @var int
     */
    protected $series_zone = Vod_Series_Card_View::ZONE_BUTTONS;

    /**
     * Series page: the selected button, MENU_*
     *
     * @var int
     */
    protected $series_btn = self::MENU_WATCH;

    /**
     * Series page: index of the open season
     *
     * @var int
     */
    protected $series_season = 0;

    /**
     * Series page: index of the selected episode in the open season
     *
     * @var int
     */
    protected $series_ep = 0;

    /**
     * Series page: first shown line of the description
     *
     * @var int
     */
    protected $series_desc_top = 0;

    /**
     * Series page: the open menu of the 'Version' button, null - closed. sel, top and the items:
     * list of array(param PARAM_VOD_SELECTED_*, choice id, caption, checked, starts a group)
     *
     * @var array|null
     */
    protected $series_menu = null;

    ///////////////////////////////////////////////////////////////////////

    /**
     * Only the movie and its playlist: the playback invalidates the card by this url
     *
     * @param string $movie_id
     * @return false|string
     */
    public static function make_vod_media_url_str($movie_id)
    {
        return MediaURL::encode(Vod_Context::add_playlist_id(array(PARAM_SCREEN_ID => static::ID, PARAM_MOVIE_ID => $movie_id)));
    }

    /**
     * @inheritDoc
     */
    public function get_action_map(MediaURL $media_url, &$plugin_cookies)
    {
        // the actions bring the movie and its playlist themselves, as the gcomps screens of shell_ext and Melange do
        $params = self::make_action_params($media_url->{PARAM_MOVIE_ID}, safe_get_value($media_url, PARAM_PLAYLIST_ID));

        $actions = array();
        foreach (array(GUI_EVENT_KEY_UP, GUI_EVENT_KEY_DOWN, GUI_EVENT_KEY_LEFT, GUI_EVENT_KEY_RIGHT, GUI_EVENT_KEY_ENTER, GUI_EVENT_KEY_RETURN,
                     GUI_EVENT_KEY_PLAY, GUI_EVENT_KEY_P_PLUS, GUI_EVENT_KEY_P_MINUS, GUI_EVENT_KEY_D_BLUE, GUI_EVENT_KEY_B_GREEN) as $key) {
            $actions[$key] = User_Input_Handler_Registry::create_action($this, $key, null, $params);
        }

        return $actions;
    }

    /**
     * @param string $movie_id
     * @param string|null $playlist_id
     * @return array
     */
    protected static function make_action_params($movie_id, $playlist_id)
    {
        return array(PARAM_MOVIE_ID => $movie_id, PARAM_PLAYLIST_ID => $playlist_id);
    }

    /**
     * @inheritDoc
     */
    public function get_folder_view(MediaURL $media_url, &$plugin_cookies)
    {
        return $this->get_folder_view_v2($media_url, null, $plugin_cookies);
    }

    /**
     * @param MediaURL $media_url
     * @param string|null $sel_state selection of the reloaded screen
     * @param object $plugin_cookies
     * @return array
     */
    public function get_folder_view_v2(MediaURL $media_url, $sel_state, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $state = is_string($sel_state) ? json_decode($sel_state, true) : null;
        $movie = $this->plugin->vod->get_loaded_movie($media_url->{PARAM_MOVIE_ID});
        $info = is_null($movie) ? array() : $movie->get_movie_info();

        $this->state_key = self::make_state_key($media_url->{PARAM_MOVIE_ID}, safe_get_value($media_url, PARAM_PLAYLIST_ID));
        $this->apply_sel_state($media_url->{PARAM_MOVIE_ID}, $movie, $state);

        return array(
            PluginFolderView::multiple_views_supported => false,
            PluginFolderView::archive => null,
            PluginFolderView::folder_type => null,
            PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
            PluginFolderView::data => array(
                PluginGCompsFolderView::window_def => $this->get_window($media_url->{PARAM_MOVIE_ID}, $info),
                PluginGCompsFolderView::sel_state => $this->get_sel_state(),
                PluginGCompsFolderView::actions => $this->get_action_map($media_url, $plugin_cookies),
                PluginGCompsFolderView::timer => null,
            ),
        );
    }

    /**
     * Sets the focus of the card from its saved selection state (get_sel_state()), the defaults without it
     *
     * @param string $movie_id
     * @param Movie|null $movie
     * @param array|null $state
     * @return void
     */
    protected function apply_sel_state($movie_id, $movie, $state)
    {
        $sel = isset($state['sel']) ? (int)$state['sel'] : self::MENU_WATCH;
        $this->menu_sel = in_array($sel, $this->get_menu_ids($movie_id), true) ? $sel : self::MENU_WATCH;
        $this->desc_top = isset($state['top']) ? max(0, (int)$state['top']) : 0;

        $has_seasons = !is_null($movie) && $movie->has_seasons();
        $this->focus = $this->menu_sel === self::MENU_EPISODES && isset($state['focus']) && (int)$state['focus'] === self::FOCUS_LIST
            ? self::FOCUS_LIST : self::FOCUS_MENU;
        $this->list_level = isset($state['level']) ? (int)$state['level'] : ($has_seasons ? self::LEVEL_SEASONS : self::LEVEL_SERIES);
        if (!$has_seasons) {
            $this->list_level = self::LEVEL_SERIES;
        }
        $this->list_season = isset($state['season']) ? (string)$state['season'] : '';
        $this->list_sel = isset($state['list_sel']) ? max(0, (int)$state['list_sel']) : 0;
        $this->list_top = isset($state['list_top']) ? max(0, (int)$state['list_top']) : 0;
        $this->season_sel = isset($state['season_sel']) ? max(0, (int)$state['season_sel']) : 0;

        if ($this->is_series_view($movie)) {
            $this->load_series_state($movie, $state);
        }
    }

    /**
     * @param string $movie_id
     * @param string|null $playlist_id
     * @return string
     */
    protected static function make_state_key($movie_id, $playlist_id)
    {
        return "$playlist_id/$movie_id";
    }

    /**
     * The keys bring no selection state: a restarted php_server takes the focus of the card from the state file
     * written by get_sel_state(), it outlives a restart of php_server, not a reboot
     *
     * @return string
     */
    protected static function get_state_path()
    {
        return get_temp_path(static::ID . '_state.json');
    }

    /**
     * After a restart of php_server the card on the screen gets its focus back
     *
     * @param string $movie_id
     * @param string|null $playlist_id
     * @param Movie|null $movie
     * @return void
     */
    protected function restore_sel_state($movie_id, $playlist_id, $movie)
    {
        $key = self::make_state_key($movie_id, $playlist_id);
        if ($this->state_key === $key) {
            return;
        }

        $this->state_key = $key;
        $saved = file_exists(self::get_state_path()) ? parse_json_file(self::get_state_path()) : null;
        $state = null;
        if (is_array($saved) && safe_get_value($saved, 'key') === $key) {
            $state = json_decode((string)safe_get_value($saved, 'state', ''), true);
        }

        hd_debug_print("Restore the card state of $key: " . (is_array($state) ? 'saved' : 'default'), true);
        $this->apply_sel_state($movie_id, $movie, is_array($state) ? $state : null);
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        $movie_id = safe_get_value($user_input, PARAM_MOVIE_ID);
        if (empty($movie_id)) {
            return null;
        }

        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        $this->restore_sel_state($movie_id, safe_get_value($user_input, PARAM_PLAYLIST_ID), $movie);
        if ($this->is_series_view($movie)) {
            $action = $this->handle_series_input($movie, $user_input, $plugin_cookies);
            if ($action !== false) {
                return $action;
            }
        }

        $in_list = $this->focus === self::FOCUS_LIST;

        switch ($user_input->control_id) {
            case GUI_EVENT_KEY_LEFT:
                if (!$in_list) {
                    return null;
                }

                $this->focus = self::FOCUS_MENU;
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_RIGHT:
                if ($in_list || $this->menu_sel !== self::MENU_EPISODES) {
                    return null;
                }

                $this->focus = self::FOCUS_LIST;
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_RETURN:
                if (!$in_list) {
                    return Action_Factory::close_and_run();
                }

                $movie = $this->plugin->vod->get_loaded_movie($movie_id);
                if ($this->list_level === self::LEVEL_SERIES && !is_null($movie) && $movie->has_seasons()) {
                    $this->list_level = self::LEVEL_SEASONS;
                    $this->list_sel = $this->season_sel;
                    $this->list_top = max(0, $this->list_sel - self::LIST_VISIBLE + 1);
                } else {
                    $this->focus = self::FOCUS_MENU;
                }
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                if ($in_list) {
                    return $this->move_list($movie_id, $user_input->control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                }

                $ids = $this->get_menu_ids($movie_id);
                $cur = array_search($this->menu_sel, $ids, true);
                if ($cur === false) {
                    // the menu changed (the 'Select' item went away after a reload): start from its first item
                    $this->menu_sel = reset($ids);
                    return $this->make_change_menu_action($movie_id);
                }
                $pos = $cur + ($user_input->control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                if (!isset($ids[$pos])) {
                    return null;
                }

                $this->menu_sel = $ids[$pos];
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                $direction = $user_input->control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1;
                if ($in_list) {
                    return $this->move_list($movie_id, $direction * self::LIST_VISIBLE);
                }

                return $this->menu_sel === self::MENU_WATCH || $this->menu_sel === self::MENU_SELECT
                    ? $this->scroll_description($direction) : null;

            case GUI_EVENT_KEY_D_BLUE:
                // both layouts: the series page passes the key here
                return $this->toggle_favorite($movie_id);

            case GUI_EVENT_KEY_PLAY:
                if ($in_list && $this->list_level === self::LEVEL_SERIES) {
                    return $this->play_selected_series($movie_id, $user_input, $plugin_cookies);
                }

                return $this->play($movie_id, $user_input, $plugin_cookies);

            case GUI_EVENT_KEY_ENTER:
                if ($in_list) {
                    return $this->list_level === self::LEVEL_SEASONS
                        ? $this->open_selected_season($movie_id)
                        : $this->play_selected_series($movie_id, $user_input, $plugin_cookies);
                }

                if ($this->menu_sel === self::MENU_FAVORITE) {
                    return $this->toggle_favorite($movie_id);
                }

                if ($this->menu_sel === self::MENU_EPISODES) {
                    $this->focus = self::FOCUS_LIST;
                    return $this->make_change_menu_action($movie_id);
                }

                if ($this->menu_sel === self::MENU_SELECT) {
                    return $this->make_select_menu($movie_id, safe_get_value($user_input, PARAM_PLAYLIST_ID));
                }

                return $this->watch($movie_id, $user_input, $plugin_cookies);

            case self::ACTION_QUALITY_SELECTED:
                $this->plugin->set_vod_setting(PARAM_VOD_SELECTED_QUALITY, $user_input->quality);
                return $this->make_change_menu_action($movie_id);

            case self::ACTION_AUDIO_SELECTED:
                $this->plugin->set_vod_setting(PARAM_VOD_SELECTED_AUDIO, $user_input->audio);
                return $this->make_change_menu_action($movie_id);
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    // Actions

    /**
     * Items of the menu in their order. "Episodes" is for a movie with seasons or several series
     *
     * @param string $movie_id
     * @return int[]
     */
    protected function get_menu_ids($movie_id)
    {
        $ids = array(self::MENU_WATCH);
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if (!is_null($movie)) {
            list($qualities, $audios) = $this->get_choices($movie);
            if (count($qualities) > 1 || count($audios) > 1) {
                $ids[] = self::MENU_SELECT;
            }
        }
        if (!is_null($movie) && ($movie->has_seasons() || count($movie->get_series_list()) > 1)) {
            $ids[] = self::MENU_EPISODES;
        }
        $ids[] = self::MENU_FAVORITE;

        return $ids;
    }

    /**
     * Items of the list in the right panel
     *
     * @param Movie $movie
     * @return array id, name, description, poster
     */
    protected function get_list_items($movie)
    {
        $items = array();
        if ($this->list_level === self::LEVEL_SEASONS) {
            foreach ($movie->get_seasons_list() as $season) {
                $items[] = array('id' => (string)$season->id, 'name' => empty($season->name) ? $season->id : $season->name,
                    'desc' => $season->description, 'poster' => $season->poster);
            }

            return $items;
        }

        $has_seasons = $movie->has_seasons();
        foreach ($movie->get_series_list() as $series_id => $series) {
            if (!$has_seasons || $series->season_id === $this->list_season) {
                $items[] = array('id' => (string)$series_id, 'name' => $series->name, 'desc' => $series->description, 'poster' => $series->poster);
            }
        }

        return $items;
    }

    /**
     * @param string $movie_id
     * @param int $delta
     * @return array|null
     */
    protected function move_list($movie_id, $delta)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if (is_null($movie)) {
            return null;
        }

        $count = count($this->get_list_items($movie));
        $sel = max(0, min($count - 1, $this->list_sel + $delta));
        if ($sel === $this->list_sel) {
            return null;
        }

        $this->list_sel = $sel;
        if ($sel < $this->list_top) {
            $this->list_top = $sel;
        } else if ($sel >= $this->list_top + self::LIST_VISIBLE) {
            $this->list_top = $sel - self::LIST_VISIBLE + 1;
        }

        return $this->make_change_menu_action($movie_id);
    }

    /**
     * @param string $movie_id
     * @return array|null
     */
    protected function open_selected_season($movie_id)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if (is_null($movie)) {
            return null;
        }

        $items = $this->get_list_items($movie);
        if (!isset($items[$this->list_sel])) {
            return null;
        }

        $this->season_sel = $this->list_sel;
        $this->list_season = $items[$this->list_sel]['id'];
        $this->list_level = self::LEVEL_SERIES;
        $this->list_sel = 0;
        $this->list_top = 0;

        return $this->make_change_menu_action($movie_id);
    }

    /**
     * The playback of the series with the chosen quality and audio
     *
     * @param string $movie_id
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function play_selected_series($movie_id, $user_input, &$plugin_cookies)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if (is_null($movie)) {
            return null;
        }

        $items = $this->get_list_items($movie);
        if (!isset($items[$this->list_sel])) {
            return null;
        }

        return Starnet_Vod_Movie_List_Screen::play_series($this->plugin, $movie_id, $items[$this->list_sel]['id'], $user_input, $plugin_cookies);
    }

    /**
     * "Watch": a series continues from the last viewing, a single movie plays at once. The quality and the audio are
     * the chosen ones ("Select"), the default ones when nothing is chosen
     *
     * @param string $movie_id
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function watch($movie_id, $user_input, &$plugin_cookies)
    {
        if (is_null($this->plugin->vod->get_loaded_movie($movie_id))) {
            return Action_Factory::show_title_dialog(TR::t('err_load_vod'), TR::t('warn_msg5'));
        }

        return $this->play($movie_id, $user_input, $plugin_cookies);
    }

    /**
     * Qualities and audios of the movie the user can choose from, without 'auto'. The audios are those of the chosen
     * quality. The series of a movie have the same variants, the first series that has them is taken
     *
     * @param Movie $movie
     * @return array array(quality id => name, audio id => name)
     */
    protected function get_choices($movie)
    {
        $qualities = array();
        $audios = array();
        foreach ($movie->get_series_list() as $series_id => $series) {
            $qualities = $movie->get_qualities($series_id);
            unset($qualities['auto']);
            if (empty($qualities)) continue;

            $current = $this->get_current_choice(PARAM_VOD_SELECTED_QUALITY, $qualities);
            if ($current !== 'auto') {
                $audios = $movie->get_audios($series_id, $current);
                $audios = is_array($audios) ? $audios : array();
                unset($audios['auto']);
            }
            break;
        }

        return array($qualities, $audios);
    }

    /**
     * @param string $param PARAM_VOD_SELECTED_QUALITY or PARAM_VOD_SELECTED_AUDIO
     * @param array $choices id => name
     * @return string the saved choice, 'auto' if it is not one of the choices
     */
    protected function get_current_choice($param, $choices)
    {
        $current = (string)$this->plugin->get_vod_setting($param, 'auto');
        return isset($choices[$current]) ? $current : 'auto';
    }

    /**
     * Caption of the "Select" item: the chosen quality and audio
     *
     * @param string $movie_id
     * @return string
     */
    protected function get_select_caption($movie_id)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        $parts = array();
        if (!is_null($movie)) {
            list($qualities, $audios) = $this->get_choices($movie);
            foreach (array(PARAM_VOD_SELECTED_QUALITY => $qualities, PARAM_VOD_SELECTED_AUDIO => $audios) as $param => $choices) {
                if (count($choices) < 2) continue;

                $current = $this->get_current_choice($param, $choices);
                $parts[] = $current === 'auto' ? TR::load('by_default') : $choices[$current];
            }
        }

        return TR::load('vod_card_select__1', implode(', ', $parts));
    }

    /**
     * Popup menu of the "Select" item: the qualities, then the audios of the chosen quality. A choice only changes
     * the caption of the item, the playback starts from "Watch"
     *
     * @param string $movie_id
     * @param string|null $playlist_id
     * @return array|null
     */
    protected function make_select_menu($movie_id, $playlist_id)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if (is_null($movie)) {
            return null;
        }

        $params = self::make_action_params($movie_id, $playlist_id);
        list($qualities, $audios) = $this->get_choices($movie);
        $lists = array(
            array(PARAM_VOD_SELECTED_QUALITY, self::ACTION_QUALITY_SELECTED, 'quality', $qualities),
            array(PARAM_VOD_SELECTED_AUDIO, self::ACTION_AUDIO_SELECTED, 'audio', $audios),
        );

        $menu_items = array();
        foreach ($lists as $list) {
            list($param, $action, $key_name, $choices) = $list;
            if (count($choices) < 2) continue;

            if (!empty($menu_items)) {
                $menu_items[] = Control_Factory::menu_separator();
            }

            $current = $this->get_current_choice($param, $choices);
            foreach (safe_merge_array(array('auto' => TR::t('by_default')), $choices) as $key => $name) {
                $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, $action, $name,
                    (string)$key === $current ? 'check.png' : null,
                    safe_merge_array($params, array($key_name => (string)$key)));
            }
        }

        return empty($menu_items) ? null : Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * @param string $movie_id
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function play($movie_id, $user_input, &$plugin_cookies)
    {
        $action = Starnet_Vod_Movie_List_Screen::play_movie($this->plugin, $movie_id, $user_input, $plugin_cookies);
        return $action === false ? Action_Factory::show_title_dialog(TR::t('err_channel_cant_start'), TR::t('warn_msg5')) : $action;
    }

    /**
     * The opened lists under the card get the new star, the card only changes its menu
     *
     * @param string $movie_id
     * @return array
     */
    protected function toggle_favorite($movie_id)
    {
        $in_favorites = $this->plugin->is_channel_in_order(VOD_FAV_GROUP_ID, $movie_id);
        $this->plugin->change_vod_favorites($in_favorites ? PLUGIN_FAVORITES_OP_REMOVE : PLUGIN_FAVORITES_OP_ADD, $movie_id);

        // all folders except this card; the changed caption of the item shows the result, no message
        return Action_Factory::invalidate_folders(array(self::make_vod_media_url_str($movie_id)), $this->make_change_menu_action($movie_id), true);
    }

    /**
     * @param string $movie_id
     * @param array|null $post_action
     * @return array
     */
    protected function make_change_menu_action($movie_id, $post_action = null)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if ($this->is_series_view($movie)) {
            $change = GComps_Factory::get_change_def('page', null, null, null, null,
                Vod_Series_Card_View::get_defs($this->get_series_data($movie_id, $movie)), GCOMP_TRANSITION_NONE);
            return Action_Factory::change_gcomps(array($change), $post_action, 0, $this->get_sel_state());
        }

        $changes = array(
            GComps_Factory::get_change_def('menu', null, null, null, null, $this->get_menu_children($movie_id), GCOMP_TRANSITION_NONE),
            GComps_Factory::get_change_def('right', null, null, null, null, $this->get_right_children($movie_id), GCOMP_TRANSITION_NONE),
        );

        return Action_Factory::change_gcomps($changes, $post_action, 0, $this->get_sel_state());
    }

    /**
     * @param int $direction
     * @return array|null
     */
    protected function scroll_description($direction)
    {
        $top = max(0, min($this->desc_max_top, $this->desc_top + $direction * $this->get_desc_page()));
        if ($top === $this->desc_top) {
            return null;
        }

        $this->desc_top = $top;
        $change = GComps_Factory::get_change_def('desc_lines', $this->get_desc_lines_geom(), null, null, null, null, GCOMP_TRANSITION_NONE);
        return Action_Factory::change_gcomps(array($change), null, 0, $this->get_sel_state());
    }

    /**
     * @return string
     */
    protected function get_sel_state()
    {
        $state = json_encode(array(
            'sel' => $this->menu_sel,
            'top' => $this->desc_top,
            'focus' => $this->focus,
            'level' => $this->list_level,
            'season' => $this->list_season,
            'list_sel' => $this->list_sel,
            'list_top' => $this->list_top,
            'season_sel' => $this->season_sel,
            'series_zone' => $this->series_zone,
            'series_btn' => $this->series_btn,
            'series_season' => $this->series_season,
            'series_ep' => $this->series_ep,
            'series_desc_top' => $this->series_desc_top,
        ));

        if ($this->state_key !== null) {
            store_to_json_file(self::get_state_path(), array('key' => $this->state_key, 'state' => $state));
        }

        return $state;
    }

    ///////////////////////////////////////////////////////////////////////
    // Series page

    /**
     * A loaded movie gets the series page; a movie without seasons and with one series has it without the seasons and
     * the episodes (is_single_movie()). The old page is left for a movie that could not be loaded
     *
     * @param Movie|null $movie
     * @return bool
     */
    protected function is_series_view($movie)
    {
        return !is_null($movie);
    }

    /**
     * @param Movie $movie
     * @return bool a movie without seasons and with one series at most
     */
    protected static function is_single_movie($movie)
    {
        return !$movie->has_seasons() && count($movie->get_series_list()) <= 1;
    }

    /**
     * @param Movie $movie
     * @return Movie_Season[] the seasons in their order, none for a movie without seasons
     */
    protected static function get_card_seasons($movie)
    {
        return $movie->has_seasons() ? array_values($movie->get_seasons_list()) : array();
    }

    /**
     * Ids of the series of a season in their order, all series of a movie without seasons
     *
     * @param Movie $movie
     * @param int $season_index
     * @return string[]
     */
    protected static function get_season_series_ids($movie, $season_index)
    {
        $seasons = self::get_card_seasons($movie);
        $season_id = isset($seasons[$season_index]) ? (string)$seasons[$season_index]->id : null;

        $ids = array();
        foreach ($movie->get_series_list() as $series_id => $series) {
            if (is_null($season_id) || $series->season_id === $season_id) {
                $ids[] = (string)$series_id;
            }
        }

        return $ids;
    }

    /**
     * The series "Watch" plays: the last watched one, the next one if it is watched to the end, else the first
     *
     * @param Movie $movie
     * @return array index of its season, index in the season; -1, -1 if the movie has no series
     */
    protected function get_offered_episode($movie)
    {
        $series_id = Starnet_Vod_Movie_List_Screen::get_series_to_play($this->plugin, $movie);
        $season_count = max(1, count(self::get_card_seasons($movie)));
        for ($season = 0; $season < $season_count; $season++) {
            $ids = self::get_season_series_ids($movie, $season);
            if (empty($ids)) continue;

            $pos = is_null($series_id) ? 0 : array_search((string)$series_id, $ids, true);
            if ($pos !== false) {
                return array($season, $pos);
            }
        }

        return array(-1, -1);
    }

    /**
     * Episode the row selects when a season is opened: the offered one if it is of this season, else the first not
     * watched one, else the first
     *
     * @param Movie $movie
     * @param int $season_index
     * @param array $history series id => history row
     * @return int
     */
    protected function get_default_episode($movie, $season_index, $history)
    {
        list($offered_season, $offered_ep) = $this->get_offered_episode($movie);
        if ($offered_season === $season_index) {
            return $offered_ep;
        }

        foreach (self::get_season_series_ids($movie, $season_index) as $i => $series_id) {
            if (!isset($history[$series_id]) || !$history[$series_id][COLUMN_WATCHED]) {
                return $i;
            }
        }

        return 0;
    }

    /**
     * @param string $movie_id
     * @return array series id => history row
     */
    protected function get_series_history($movie_id)
    {
        $history = array();
        foreach ($this->plugin->get_vod_history($movie_id) as $row) {
            $history[(string)$row[COLUMN_SERIES_ID]] = $row;
        }

        return $history;
    }

    /**
     * The state of the series page from the selection of the reloaded screen, the offered episode without it
     *
     * @param Movie $movie
     * @param array|null $state
     * @return void
     */
    protected function load_series_state($movie, $state)
    {
        $this->series_menu = null;
        $season_count = count(self::get_card_seasons($movie));
        if (isset($state['series_zone'])) {
            $this->series_zone = (int)$state['series_zone'];
            $this->series_btn = (int)$state['series_btn'];
            $this->series_season = max(0, min(max(0, $season_count - 1), (int)$state['series_season']));
            $this->series_ep = max(0, (int)$state['series_ep']);
            $this->series_desc_top = isset($state['series_desc_top']) ? max(0, (int)$state['series_desc_top']) : 0;
        } else {
            list($season, $ep) = $this->get_offered_episode($movie);
            $this->series_zone = Vod_Series_Card_View::ZONE_BUTTONS;
            $this->series_btn = self::MENU_WATCH;
            $this->series_season = max(0, $season);
            $this->series_ep = max(0, $ep);
            $this->series_desc_top = 0;
        }

        if (!in_array($this->series_btn, $this->get_series_buttons($movie), true)) {
            $this->series_btn = self::MENU_WATCH;
        }
        $this->series_ep = min($this->series_ep, max(0, count(self::get_season_series_ids($movie, $this->series_season)) - 1));
        if (!in_array($this->series_zone, $this->get_series_zones($movie), true)) {
            $this->series_zone = Vod_Series_Card_View::ZONE_BUTTONS;
        }
    }

    /**
     * @param Movie $movie
     * @return int[] buttons of the series page in their order, MENU_*
     */
    protected function get_series_buttons($movie)
    {
        $ids = array(self::MENU_WATCH);
        list($qualities, $audios) = $this->get_choices($movie);
        if (count($qualities) > 1 || count($audios) > 1) {
            $ids[] = self::MENU_SELECT;
        }
        if ($movie->has_trailer()) {
            $ids[] = self::MENU_TRAILER;
        }
        if (!is_null($this->get_selected_series_id($movie))) {
            $ids[] = self::MENU_WATCHED;
        }
        $ids[] = self::MENU_FAVORITE;

        return $ids;
    }

    /**
     * @param Movie $movie
     * @return int[] zones the focus can go to, from the top
     */
    protected function get_series_zones($movie)
    {
        $zones = array(Vod_Series_Card_View::ZONE_BUTTONS);
        if (count(self::get_card_seasons($movie)) > 1) {
            $zones[] = Vod_Series_Card_View::ZONE_SEASONS;
        }
        if (!self::is_single_movie($movie) && count(self::get_season_series_ids($movie, $this->series_season)) > 0) {
            $zones[] = Vod_Series_Card_View::ZONE_EPISODES;
        }

        return $zones;
    }

    /**
     * Keys of the series page
     *
     * @param Movie $movie
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null|false false - not a key of the page, the common handling goes on
     */
    protected function handle_series_input($movie, $user_input, &$plugin_cookies)
    {
        $movie_id = $movie->get_id();
        $zone = $this->series_zone;
        $control_id = $user_input->control_id;

        if (!is_null($this->series_menu)) {
            return $this->handle_series_menu_input($movie, $control_id);
        }

        switch ($control_id) {
            case GUI_EVENT_KEY_LEFT:
            case GUI_EVENT_KEY_RIGHT:
                $delta = $control_id === GUI_EVENT_KEY_LEFT ? -1 : 1;
                if ($zone === Vod_Series_Card_View::ZONE_BUTTONS) {
                    $ids = $this->get_series_buttons($movie);
                    $pos = array_search($this->series_btn, $ids, true);
                    $pos = $pos === false ? 0 : $pos + $delta;
                    if (!isset($ids[$pos])) {
                        return null;
                    }
                    $this->series_btn = $ids[$pos];
                } else if ($zone === Vod_Series_Card_View::ZONE_SEASONS) {
                    $season = $this->series_season + $delta;
                    if ($season < 0 || $season >= count(self::get_card_seasons($movie))) {
                        return null;
                    }
                    $this->series_season = $season;
                    $this->series_ep = $this->get_default_episode($movie, $season, $this->get_series_history($movie_id));
                } else {
                    return $this->move_series_episode($movie, $delta);
                }
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                $zones = $this->get_series_zones($movie);
                $pos = array_search($zone, $zones, true);
                $pos = $pos === false ? 0 : $pos + ($control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                if (!isset($zones[$pos])) {
                    return null;
                }
                $this->series_zone = $zones[$pos];
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                $direction = $control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1;
                if ($zone === Vod_Series_Card_View::ZONE_EPISODES) {
                    return $this->move_series_episode($movie, $direction * Vod_Series_Card_View::ROW_VISIBLE);
                }
                return $this->scroll_series_description($movie, $direction);

            case GUI_EVENT_KEY_B_GREEN:
                return $this->toggle_episode_watched($movie);

            case GUI_EVENT_KEY_RETURN:
                if ($zone === Vod_Series_Card_View::ZONE_BUTTONS) {
                    return Action_Factory::close_and_run();
                }
                $this->series_zone = Vod_Series_Card_View::ZONE_BUTTONS;
                $this->series_btn = self::MENU_WATCH;
                return $this->make_change_menu_action($movie_id);

            case GUI_EVENT_KEY_PLAY:
                if ($zone === Vod_Series_Card_View::ZONE_EPISODES) {
                    return $this->play_series_episode($movie, $user_input, $plugin_cookies);
                }
                return $this->play($movie_id, $user_input, $plugin_cookies);

            case GUI_EVENT_KEY_ENTER:
                if ($zone === Vod_Series_Card_View::ZONE_EPISODES) {
                    return $this->play_series_episode($movie, $user_input, $plugin_cookies);
                }

                if ($zone === Vod_Series_Card_View::ZONE_SEASONS) {
                    $this->series_zone = Vod_Series_Card_View::ZONE_EPISODES;
                    return $this->make_change_menu_action($movie_id);
                }

                if ($this->series_btn === self::MENU_FAVORITE) {
                    return $this->toggle_favorite($movie_id);
                }

                if ($this->series_btn === self::MENU_WATCHED) {
                    return $this->toggle_episode_watched($movie);
                }

                if ($this->series_btn === self::MENU_SELECT) {
                    return $this->open_series_menu($movie);
                }

                if ($this->series_btn === self::MENU_TRAILER) {
                    return $this->play_trailer($movie);
                }

                return $this->watch($movie_id, $user_input, $plugin_cookies);
        }

        return false;
    }

    /**
     * Opens the menu of the 'Version' button over it (the popup menu of the firmware is always in the middle of the
     * screen): the qualities, then the audios of the chosen quality, the current choice is selected
     *
     * @param Movie $movie
     * @return array|null
     */
    protected function open_series_menu($movie)
    {
        list($qualities, $audios) = $this->get_choices($movie);
        $items = array();
        $sel = -1;
        foreach (array(PARAM_VOD_SELECTED_QUALITY => $qualities, PARAM_VOD_SELECTED_AUDIO => $audios) as $param => $choices) {
            if (count($choices) < 2) continue;

            $current = $this->get_current_choice($param, $choices);
            $group = true;
            foreach (safe_merge_array(array('auto' => TR::load('by_default')), $choices) as $key => $name) {
                $checked = (string)$key === $current;
                if ($checked && $sel < 0) {
                    $sel = count($items);
                }
                $items[] = array($param, (string)$key, (string)$name, $checked, $group);
                $group = false;
            }
        }

        if (empty($items)) {
            return null;
        }

        $sel = max(0, $sel);
        $visible = Vod_Series_Card_View::get_menu_visible(self::is_single_movie($movie));
        $this->series_menu = array('items' => $items, 'sel' => $sel, 'top' => max(0, min($sel, count($items) - $visible)));
        return $this->make_change_menu_action($movie->get_id());
    }

    /**
     * Keys of the open 'Version' menu: up/down and P+/P- move, OK takes the choice, Return closes, the rest wait
     *
     * @param Movie $movie
     * @param string $control_id
     * @return array|null
     */
    protected function handle_series_menu_input($movie, $control_id)
    {
        $menu = &$this->series_menu;
        $count = count($menu['items']);
        $visible = Vod_Series_Card_View::get_menu_visible(self::is_single_movie($movie));

        switch ($control_id) {
            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                $step = $control_id === GUI_EVENT_KEY_UP || $control_id === GUI_EVENT_KEY_DOWN ? 1 : max(1, $visible - 1);
                $up = $control_id === GUI_EVENT_KEY_UP || $control_id === GUI_EVENT_KEY_P_PLUS;
                $sel = max(0, min($count - 1, $menu['sel'] + ($up ? -$step : $step)));
                if ($sel === $menu['sel']) {
                    return null;
                }
                $menu['sel'] = $sel;
                if ($sel < $menu['top']) {
                    $menu['top'] = $sel;
                } else if ($sel >= $menu['top'] + $visible) {
                    $menu['top'] = $sel - $visible + 1;
                }
                break;

            case GUI_EVENT_KEY_ENTER:
                list($param, $key) = $menu['items'][$menu['sel']];
                $this->plugin->set_vod_setting($param, $key);
                $this->series_menu = null;
                break;

            case GUI_EVENT_KEY_RETURN:
                $this->series_menu = null;
                break;

            default:
                return null;
        }

        return $this->make_change_menu_action($movie->get_id());
    }

    /**
     * @param Movie $movie
     * @param int $delta
     * @return array|null
     */
    protected function move_series_episode($movie, $delta)
    {
        $count = count(self::get_season_series_ids($movie, $this->series_season));
        $ep = max(0, min($count - 1, $this->series_ep + $delta));
        if ($ep === $this->series_ep) {
            return null;
        }

        $this->series_ep = $ep;
        return $this->make_change_menu_action($movie->get_id());
    }

    /**
     * P+/P- outside the row of the episodes: the description by a page, the last line of the page stays on the screen
     *
     * @param Movie $movie
     * @param int $direction -1 up, 1 down
     * @return array|null
     */
    protected function scroll_series_description($movie, $direction)
    {
        list(, $visible, $lines) = Vod_Series_Card_View::get_desc_layout($this->get_series_data($movie->get_id(), $movie));
        $max_top = max(0, count($lines) - $visible);
        $top = max(0, min($max_top, $this->series_desc_top + $direction * max(1, $visible - 1)));
        if ($top === $this->series_desc_top) {
            return null;
        }

        $this->series_desc_top = $top;
        return $this->make_change_menu_action($movie->get_id());
    }

    /**
     * @param Movie $movie
     * @return string|null id of the selected episode of the open season (the focus can be elsewhere)
     */
    protected function get_selected_series_id($movie)
    {
        $ids = self::get_season_series_ids($movie, $this->series_season);
        return isset($ids[$this->series_ep]) ? $ids[$this->series_ep] : null;
    }

    /**
     * "Watched" mark of the selected episode on or off (the green key, the "Watched" button): off removes its history
     * (the position too), on marks it watched to the end. The history and other lists under the card get the change,
     * the card redraws the row and the buttons
     *
     * @param Movie $movie
     * @return array|null
     */
    protected function toggle_episode_watched($movie)
    {
        $movie_id = $movie->get_id();
        $series_id = $this->get_selected_series_id($movie);
        if (is_null($series_id)) {
            return null;
        }

        if ($this->plugin->get_vod_history_params($movie_id, $series_id, COLUMN_WATCHED)) {
            $this->plugin->remove_vod_history_part($movie_id, $series_id);
        } else {
            $this->plugin->set_vod_history($movie_id, $series_id, array(COLUMN_WATCHED => 1, COLUMN_TIMESTAMP => time()));
        }

        // all folders except this card
        return Action_Factory::invalidate_folders(array(self::make_vod_media_url_str($movie_id)), $this->make_change_menu_action($movie_id), true);
    }

    /**
     * @param Movie $movie
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function play_series_episode($movie, $user_input, &$plugin_cookies)
    {
        $ids = self::get_season_series_ids($movie, $this->series_season);
        if (!isset($ids[$this->series_ep])) {
            return null;
        }

        return Starnet_Vod_Movie_List_Screen::play_series($this->plugin, $movie->get_id(), $ids[$this->series_ep], $user_input, $plugin_cookies);
    }

    /**
     * The trailer of the movie, the card stays as it is under the player
     *
     * @param Movie $movie
     * @return array|null
     */
    protected function play_trailer($movie)
    {
        $vod_info = $movie->get_trailer_vod_info();
        return is_null($vod_info) ? null : Action_Factory::vod_play($vod_info);
    }

    /**
     * Label of a season tab: its number, the place in the list for a season without a numeric id
     *
     * @param Movie_Season $season
     * @param int $index
     * @return string
     */
    protected static function get_season_label($season, $index)
    {
        $id = trim((string)$season->id);
        return ctype_digit($id) ? (string)(int)$id : (string)($index + 1);
    }

    /**
     * "S1 E3", "E3" without seasons
     *
     * @param Movie $movie
     * @param int $season_index
     * @param int $ep_index
     * @return string
     */
    protected static function get_episode_code($movie, $season_index, $ep_index)
    {
        $seasons = self::get_card_seasons($movie);
        $code = 'E' . ($ep_index + 1);
        return isset($seasons[$season_index]) ? 'S' . self::get_season_label($seasons[$season_index], $season_index) . " $code" : $code;
    }

    /**
     * The title of an episode: its name with the number in front unless the name already has it ("Серия 5")
     *
     * @param string $name
     * @param int $num
     * @return string
     */
    protected static function get_episode_title($name, $num)
    {
        // the providers give the name as the marker of 'vod_screen_series__1' ("Эпизод: %s") or already loaded:
        // the firmware does not translate a marker glued to the number, and the prefix says nothing in the row
        $name = trim(str_replace(array("\r", "\n"), ' ', TR::translate((string)$name)));
        $prefix = trim(TR::load('vod_screen_series__1', ''));
        if ($prefix !== '' && strpos($name, $prefix) === 0) {
            $name = trim(substr($name, strlen($prefix)));
        }

        // no title, only a number: "Эпизод: 2"
        if ($name === '' || ctype_digit($name)) {
            return TR::load('vod_screen_series__1', $name === '' ? $num : $name);
        }

        return preg_match('/(^|\D)0*' . $num . '(\D|$)/', $name) ? $name : "$num. $name";
    }

    /**
     * The line under an episode: watched or what is left of it
     *
     * @param array|null $row history row
     * @return array the text, the watched part 0..1
     */
    protected static function get_episode_progress($row)
    {
        if (empty($row)) {
            return array('', 0);
        }

        if ($row[COLUMN_WATCHED]) {
            return array(TR::load('vod_card_watched'), 0);
        }

        $duration = (int)$row[COLUMN_DURATION];
        $position = max(0, min((int)$row[COLUMN_POSITION], $duration));
        if ($duration <= 0 || $position <= 0) {
            return array('', 0);
        }

        $left = TR::load('vod_card_min__1', (int)ceil(($duration - $position) / 60));
        $total = TR::load('vod_card_min__1', (int)round($duration / 60));
        return array(TR::load('vod_card_left__2', $left, $total), $position / $duration);
    }

    /**
     * "8 сезонов": the form of the word by the count, the forms are "one|few|many" (ru), "one|other" (en) or one form
     *
     * @param int $count
     * @param string $forms_key
     * @return string
     */
    protected static function get_count_text($count, $forms_key)
    {
        $forms = explode('|', TR::load($forms_key));
        if (count($forms) >= 3) {
            $n10 = $count % 10;
            $n100 = $count % 100;
            if ($n10 === 1 && $n100 !== 11) {
                $form = $forms[0];
            } else if ($n10 >= 2 && $n10 <= 4 && ($n100 < 12 || $n100 > 14)) {
                $form = $forms[1];
            } else {
                $form = $forms[2];
            }
        } else if (count($forms) === 2) {
            $form = $count === 1 ? $forms[0] : $forms[1];
        } else {
            $form = $forms[0];
        }

        return "$count " . trim($form);
    }

    /**
     * What Vod_Series_Card_View draws
     *
     * @param string $movie_id
     * @param Movie $movie
     * @return array
     */
    protected function get_series_data($movie_id, $movie)
    {
        $info = $movie->get_movie_info();
        $seasons = self::get_card_seasons($movie);
        $history = $this->get_series_history($movie_id);
        $single = self::is_single_movie($movie);

        $chips = Vod_Series_Card_View::get_info_chips($info);
        $length = (int)safe_get_value($info, PluginMovie::length_min, -1);
        $year = (int)safe_get_value($info, PluginMovie::year, -1);
        // label, value, lines of a long value
        $details = array(
            array(trim(TR::load('vod_screen_movie_year__1', '')), $year > 0 ? (string)$year : '', 1),
            array(trim(TR::load('vod_screen_movie_country__1', '')), trim((string)safe_get_value($info, PluginMovie::country, '')), 1),
            array(TR::load('vod_card_length'), $single && $length > 0 ? TR::load('vod_rows_length__2', (int)($length / 60), $length % 60) : '', 1),
            array(trim(TR::load('vod_screen_movie_genre__1', '')), trim((string)safe_get_value($info, PluginMovie::genres_str, '')), 1),
            array(trim(TR::load('vod_card_cast')), trim((string)safe_get_value($info, PluginMovie::actors_str, '')), 4),
        );

        $buttons = array();
        foreach ($this->get_series_buttons($movie) as $id) {
            if ($id === self::MENU_WATCH) {
                list($season, $ep) = $this->get_offered_episode($movie);
                $caption = $single || $ep < 0
                    ? TR::load('vod_card_watch') : TR::load('vod_card_watch_episode__1', self::get_episode_code($movie, $season, $ep));
                $buttons[] = array($id, $caption, get_image_path('play_small.png'));
            } else if ($id === self::MENU_SELECT) {
                $buttons[] = array($id, $this->get_select_caption($movie_id), '');
            } else if ($id === self::MENU_TRAILER) {
                $buttons[] = array($id, TR::load('vod_card_trailer'), get_image_path('trailer.png'));
            } else if ($id === self::MENU_WATCHED) {
                // what the button (and the green key) does with the selected episode
                $series_id = $this->get_selected_series_id($movie);
                $watched = isset($history[$series_id]) && $history[$series_id][COLUMN_WATCHED];
                // icon only buttons: the icon shows the state (the episode is watched, the series is in favorites)
                $buttons[] = array($id, '', get_image_path($watched ? 'eye_show.png' : 'eye_hide.png'), Vod_Series_Card_View::BTN_SOLO_ICON,
                    self::KEY_GREEN_ICON_URL);
            } else if ($this->plugin->is_channel_in_order(VOD_FAV_GROUP_ID, $movie_id)) {
                $buttons[] = array($id, '', get_image_path('fav_on.png'), Vod_Series_Card_View::BTN_SOLO_ICON,
                    self::KEY_BLUE_ICON_URL);
            } else {
                $buttons[] = array($id, '', get_image_path('fav_off.png'), Vod_Series_Card_View::BTN_SOLO_ICON,
                    self::KEY_BLUE_ICON_URL);
            }
        }

        $labels = array();
        foreach ($seasons as $i => $season) {
            $labels[] = self::get_season_label($season, $i);
        }

        $series_list = $movie->get_series_list();
        $episodes = array();
        $progress = null;
        if ($single) {
            // the watched part of the movie instead of the row of the episodes
            $series_id = $this->get_selected_series_id($movie);
            if (!is_null($series_id) && isset($history[$series_id])) {
                $progress = self::get_episode_progress($history[$series_id]);
                if ($progress[0] === '') {
                    $progress = null;
                }
            }
        }
        foreach ($single ? array() : self::get_season_series_ids($movie, $this->series_season) as $i => $series_id) {
            $series = $series_list[$series_id];
            list($line, $share) = self::get_episode_progress(isset($history[$series_id]) ? $history[$series_id] : null);
            $episodes[] = array(
                'title' => self::get_episode_title($series->name, $i + 1),
                'line' => $line,
                'poster' => is_string($series->poster) ? $series->poster : '',
                'watched' => isset($history[$series_id]) && $history[$series_id][COLUMN_WATCHED],
                'share' => $share,
            );
        }

        return array(
            'title' => (string)safe_get_value($info, PluginMovie::name, ''),
            'subtitle' => self::get_original_title($info),
            'chips' => $chips,
            'details' => $details,
            'desc' => trim(str_replace(array("\r", "\n"), ' ', (string)safe_get_value($info, PluginMovie::description, ''))),
            'desc_top' => $this->series_desc_top,
            'poster' => (string)safe_get_value($info, PluginMovie::poster_url, ''),
            'buttons' => $buttons,
            'btn_sel' => $this->series_btn,
            'season_word' => TR::load('vod_card_season'),
            'seasons' => $labels,
            'season_sel' => $this->series_season,
            'count' => self::get_count_text(count($episodes), 'vod_card_episodes_forms'),
            'episodes' => $episodes,
            'ep_sel' => $this->series_ep,
            'zone' => $this->series_zone,
            'single' => $single,
            'progress' => $progress,
            'menu' => $this->get_series_menu_data(),
        );
    }

    /**
     * @return array|null the open 'Version' menu as Vod_Series_Card_View draws it
     */
    protected function get_series_menu_data()
    {
        if (is_null($this->series_menu)) {
            return null;
        }

        $items = array();
        foreach ($this->series_menu['items'] as $item) {
            $items[] = array($item[2], $item[3], $item[4]);
        }

        return array('btn' => self::MENU_SELECT, 'items' => $items, 'sel' => $this->series_menu['sel'], 'top' => $this->series_menu['top']);
    }

    /**
     * @param array $info PluginMovie info
     * @return string the original title, empty if it is the same as the title
     */
    protected static function get_original_title($info)
    {
        $original = trim((string)safe_get_value($info, PluginMovie::name_original, ''));
        return $original === trim((string)safe_get_value($info, PluginMovie::name, '')) ? '' : $original;
    }

    ///////////////////////////////////////////////////////////////////////
    // Components

    /**
     * @param string $movie_id
     * @param array $info PluginMovie fields, empty if the movie is not loaded
     * @return array
     */
    protected function get_window($movie_id, $info)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        if ($this->is_series_view($movie)) {
            $page = GComps_Factory::get_panel_def('page', GComp_Geom::place_top_left(1920, 1080, 0, 0), null,
                Vod_Series_Card_View::get_defs($this->get_series_data($movie_id, $movie)));
            return GComps_Factory::get_window_def(array($page), null, null, self::BACKGROUND_COLOR);
        }

        $poster_url = safe_get_value($info, PluginMovie::poster_url, '');

        $defs = array();
        if (!empty($poster_url)) {
            $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(self::POSTER_W, self::POSTER_H, self::POSTER_X, self::POSTER_Y), null,
                $poster_url, true, true, self::POSTER_LOADING_URL, self::POSTER_FAILED_URL);
        }

        $defs[] = GComps_Factory::get_panel_def('menu',
            GComp_Geom::place_top_left(self::POSTER_W, self::MENU_ITEM_H * self::MENU_MAX_ITEMS, self::POSTER_X, self::MENU_Y),
            null, $this->get_menu_children($movie_id));

        $defs[] = GComps_Factory::get_panel_def('right', GComp_Geom::place_top_left(1920, 1080, 0, 0), null, $this->get_right_children($movie_id));

        return GComps_Factory::get_window_def($defs, null, null, self::BACKGROUND_COLOR);
    }

    /**
     * @param string $movie_id
     * @return array
     */
    protected function get_menu_children($movie_id)
    {
        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        $captions = array(
            self::MENU_WATCH => TR::load('vod_card_watch'),
            self::MENU_SELECT => $this->get_select_caption($movie_id),
            self::MENU_EPISODES => TR::load(!is_null($movie) && $movie->has_seasons() ? 'vod_card_episodes' : 'vod_card_series'),
            self::MENU_FAVORITE => TR::load(VOD_FAV_GROUP_CAPTION),
        );

        $defs = array();
        foreach ($this->get_menu_ids($movie_id) as $i => $id) {
            $caption = $captions[$id];
            $y = $i * self::MENU_ITEM_H;
            $selected = $id === $this->menu_sel;
            if ($selected) {
                $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::POSTER_W, self::MENU_ITEM_H, 0, $y), null,
                    $this->focus === self::FOCUS_MENU ? self::SELECTION_COLOR : self::SELECTION_DIM_COLOR);
            }

            $defs[] = self::make_label($caption, self::MENU_TEXT_DX, $y + 2, self::POSTER_W - self::MENU_TEXT_DX, $selected ? self::TITLE_COLOR : self::TEXT_COLOR);
        }

        return $defs;
    }

    /**
     * The right panel: the info of the movie, the list of the "episodes" item or only the hint of the "favorite" item
     *
     * @param string $movie_id
     * @return array
     */
    protected function get_right_children($movie_id)
    {
        if ($this->menu_sel === self::MENU_FAVORITE) {
            $hint = $this->plugin->is_channel_in_order(VOD_FAV_GROUP_ID, $movie_id) ? 'vod_card_favorite_remove_hint' : 'vod_card_favorite_add_hint';
            return array(GComps_Factory::label(GComp_Geom::place_top_left(self::INFO_W, self::TEXT_SIZE + 12, self::INFO_X, self::FAVORITE_HINT_Y), null,
                TR::load($hint), 1, self::TEXT_COLOR, self::TEXT_SIZE, null, array('halign' => HALIGN_CENTER, 'fit' => GCOMP_TEXT_FIT_APPEND_ELLIPSIS)));
        }

        $movie = $this->plugin->vod->get_loaded_movie($movie_id);
        $info = is_null($movie) ? array() : $movie->get_movie_info();

        $defs = array();
        if (!is_null($movie) && $this->menu_sel === self::MENU_EPISODES) {
            $this->add_list_defs($defs, $movie_id, $movie, $info);
        } else {
            $this->add_info_defs($defs, $movie_id, $info);
        }

        return $defs;
    }

    /**
     * @param array $defs
     * @param string $movie_id
     * @param Movie $movie
     * @param array $info
     * @return void
     */
    protected function add_list_defs(&$defs, $movie_id, $movie, $info)
    {
        $items = $this->get_list_items($movie);
        $count = count($items);
        $in_list = $this->focus === self::FOCUS_LIST;

        $defs[] = self::make_label(safe_get_value($info, PluginMovie::name, ''), self::INFO_X, 50, self::INFO_W, self::TITLE_COLOR, 48);

        if ($this->list_level === self::LEVEL_SEASONS) {
            $subtitle = TR::load('vod_card_episodes');
        } else if ($movie->has_seasons()) {
            $subtitle = $this->get_season_name($movie);
        } else {
            $subtitle = TR::load('vod_card_series');
        }
        $defs[] = self::make_label($subtitle, self::INFO_X, 120, self::INFO_W, self::SUBTITLE_COLOR);

        $last = min($count, $this->list_top + self::LIST_VISIBLE);
        for ($i = $this->list_top; $i < $last; $i++) {
            $y = self::LIST_Y + ($i - $this->list_top) * self::LIST_ROW_H;
            $selected = $in_list && $i === $this->list_sel;
            if ($selected) {
                $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::INFO_W, self::LIST_ROW_H, self::INFO_X, $y), null, self::SELECTION_COLOR);
            }

            $right = $this->list_level === self::LEVEL_SEASONS
                ? $this->get_season_right_text($movie, $items[$i]['id'])
                : $this->get_series_right_text($movie_id, $items[$i]['id']);
            $right_width = $right === '' ? 0 : Text_Width::get($right, self::LIST_DESC_SIZE);
            if ($right !== '') {
                $defs[] = self::make_label($right, self::INFO_X + self::INFO_W - $right_width - self::MENU_TEXT_DX, $y + 26, $right_width,
                    self::TEXT_COLOR, self::LIST_DESC_SIZE);
            }

            // the poster of the movie if the item has none, an image url must be a string
            $poster = $items[$i]['poster'];
            if (!is_string($poster) || $poster === '') {
                $poster = safe_get_value($info, PluginMovie::poster_url, '');
            }
            $poster_w = $this->list_level === self::LEVEL_SEASONS ? self::LIST_SEASON_POSTER_W : self::LIST_SERIES_POSTER_W;
            if (is_string($poster) && $poster !== '') {
                $defs[] = GComps_Factory::get_image_def(
                    GComp_Geom::place_top_left($poster_w, self::LIST_POSTER_H, self::INFO_X + self::MENU_TEXT_DX, $y + 3), null,
                    $poster, true, true, self::POSTER_LOADING_URL, self::POSTER_FAILED_URL);
            }

            $name_x = self::MENU_TEXT_DX + $poster_w + 16;
            $defs[] = self::make_label($items[$i]['name'], self::INFO_X + $name_x, $y + 24, self::INFO_W - $name_x - $right_width - 30,
                $selected ? self::TITLE_COLOR : self::TEXT_COLOR);
        }

        // the description of the selected item, the list has the place for it only under the rows
        if (isset($items[$this->list_sel]) && !empty($items[$this->list_sel]['desc'])) {
            $text = str_replace(array("\r", "\n"), ' ', $items[$this->list_sel]['desc']);
            foreach (Text_Width::wrap($text, self::LIST_DESC_SIZE, self::INFO_W, self::LIST_DESC_LINES) as $i => $line) {
                $defs[] = self::make_label($line, self::INFO_X, self::LIST_DESC_Y + $i * (self::LIST_DESC_SIZE + 5), self::INFO_W,
                    self::YEAR_COLOR, self::LIST_DESC_SIZE);
            }
        }

        if ($count > self::LIST_VISIBLE) {
            $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(114, 50, self::INFO_X, self::HINT_Y), null, self::SCROLL_KEYS_URL);
            $defs[] = self::make_label(TR::load('scroll_page'), self::INFO_X + 124, self::HINT_Y + 2, 600, self::TEXT_COLOR);
        }
    }

    /**
     * @param Movie $movie
     * @return string
     */
    protected function get_season_name($movie)
    {
        foreach ($movie->get_seasons_list() as $season) {
            if ((string)$season->id === $this->list_season) {
                return empty($season->name) ? $this->list_season : $season->name;
            }
        }

        return $this->list_season;
    }

    /**
     * @param Movie $movie
     * @param string $season_id
     * @return string
     */
    protected function get_season_right_text($movie, $season_id)
    {
        $count = 0;
        foreach ($movie->get_series_list() as $series) {
            if ($series->season_id === $season_id) {
                $count++;
            }
        }

        return $count === 0 ? '' : TR::load('vod_card_series_count__1', $count);
    }

    /**
     * Viewing of the series
     *
     * @param string $movie_id
     * @param string $series_id
     * @return string
     */
    protected function get_series_right_text($movie_id, $series_id)
    {
        $row = $this->plugin->get_vod_history_params($movie_id, $series_id);
        if (empty($row)) {
            return '';
        }

        if ($row[COLUMN_WATCHED]) {
            return TR::load('vod_card_watched__1', format_datetime('d.m.Y H:i', $row[COLUMN_TIMESTAMP]));
        }

        $duration = (int)$row[COLUMN_DURATION];
        if ($duration <= 0) {
            return '';
        }

        $position = max(0, min((int)$row[COLUMN_POSITION], $duration));
        return sprintf('[ %s / %s ]  %d%%', format_duration_seconds($position), format_duration_seconds($duration), (int)($position * 100 / $duration));
    }

    /**
     * @param array $defs
     * @param string $movie_id
     * @param array $info
     * @return void
     */
    protected function add_info_defs(&$defs, $movie_id, $info)
    {
        $x = self::INFO_X;
        $w = self::INFO_W;
        $y = 50;

        $title = safe_get_value($info, PluginMovie::name, '');
        $defs[] = self::make_label($title, $x, $y, $w, self::TITLE_COLOR, 48);
        $y += 70;

        $original = safe_get_value($info, PluginMovie::name_original, '');
        if (!empty($original) && $original !== $title) {
            $defs[] = self::make_label($original, $x, $y, $w, self::SUBTITLE_COLOR);
            $y += self::LINE_H + 8;
        }

        $y = $this->add_progress_defs($defs, $movie_id, $y);

        // genres and age on the left, the length on the right
        $values = array_filter(array(safe_get_value($info, PluginMovie::genres_str, ''), safe_get_value($info, PluginMovie::rate_mpaa, '')), 'strlen');
        $length = (int)safe_get_value($info, PluginMovie::length_min, -1);
        $length_text = $length > 0 ? TR::load('vod_rows_length__2', (int)($length / 60), $length % 60) : '';
        if (!empty($values) || $length_text !== '') {
            $y = self::add_left_right_line($defs, implode(' · ', $values), self::TEXT_COLOR, $length_text, $y);
        }

        // year and country on the left, the rating on the right
        $values = array();
        if ((int)safe_get_value($info, PluginMovie::year, -1) > 0) {
            $values[] = $info[PluginMovie::year];
        }
        $country = safe_get_value($info, PluginMovie::country, '');
        if (!empty($country)) {
            $values[] = $country;
        }
        $rating = safe_get_value($info, PluginMovie::rate_imdb, '');
        if (is_numeric($rating)) {
            $rating = number_format((float)$rating, 1, '.', '');
        }
        if (!empty($values) || (is_numeric($rating) && (float)$rating > 0)) {
            $is_rated = is_numeric($rating) && (float)$rating > 0;
            if ($is_rated) {
                $rating_width = Text_Width::get($rating, self::TEXT_SIZE);
                $defs[] = GComps_Factory::get_image_def(
                    GComp_Geom::place_top_left(78, 37, $x + $w - $rating_width - 88, $y + 6), null, get_image_path('imdb.png'), true);
            }
            $y = self::add_left_right_line($defs, implode(', ', $values), self::YEAR_COLOR, $is_rated ? $rating : '', $y);
        }

        $y += 10;
        $people = array(
            'vod_card_cast' => safe_get_value($info, PluginMovie::actors_str, ''),
            'vod_card_directors' => safe_get_value($info, PluginMovie::directors_str, ''),
            'vod_card_writers' => safe_get_value($info, PluginMovie::scenarios_str, ''),
        );
        foreach ($people as $key => $value) {
            if (empty($value)) continue;

            $defs[] = self::make_label(TR::load($key), $x, $y, self::INFO_LABEL_W, self::LABEL_COLOR);

            // the cast can take several lines, what does not fit is replaced by an ellipsis
            $value_w = $w - self::INFO_LABEL_W;
            $max_lines = $key === 'vod_card_cast' ? self::CAST_MAX_LINES : 1;
            foreach (Text_Width::wrap($value, self::TEXT_SIZE, $value_w, $max_lines) as $i => $line) {
                if ($i > 0) {
                    $y += self::DESC_LINE_H;
                }
                $defs[] = self::make_label($line, $x + self::INFO_LABEL_W, $y, $value_w, self::TEXT_COLOR);
            }
            $y += self::LINE_H;
        }

        $this->add_description_defs($defs, trim((string)safe_get_value($info, PluginMovie::description, '')), $y + 8);
    }

    /**
     * Date of the last viewing and the watched part
     *
     * @param array $defs
     * @param string $movie_id
     * @param int $y
     * @return int the next line
     */
    protected function add_progress_defs(&$defs, $movie_id, $y)
    {
        $last = null;
        foreach ($this->plugin->get_vod_history($movie_id) as $row) {
            if (is_null($last) || $row[COLUMN_TIMESTAMP] > $last[COLUMN_TIMESTAMP]) {
                $last = $row;
            }
        }

        if (is_null($last) || $last[COLUMN_TIMESTAMP] <= 0) {
            return $y;
        }

        $date = format_datetime('d.m.Y H:i', $last[COLUMN_TIMESTAMP]);
        if ($last[COLUMN_WATCHED]) {
            return self::add_left_right_line($defs, TR::load('vod_card_watched__1', $date), self::TEXT_COLOR, '', $y);
        }

        $progress = '';
        $duration = (int)$last[COLUMN_DURATION];
        if ($duration > 0) {
            $position = min((int)$last[COLUMN_POSITION], $duration);
            $progress = sprintf('[ %s / %s ]  %d%%', format_duration_seconds($position), format_duration_seconds($duration), (int)($position * 100 / $duration));
        }

        $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(32, 32, self::INFO_X, $y + 8), null, get_image_path('play_small.png'), true);

        return self::add_left_right_line($defs, $date, self::TEXT_COLOR, $progress, $y, 50);
    }

    /**
     * The description in a clipping panel, its inner panel moves to scroll
     *
     * @param array $defs
     * @param string $description
     * @param int $y
     * @return void
     */
    protected function add_description_defs(&$defs, $description, $y)
    {
        $this->desc_max_top = 0;
        $visible = (int)((self::INFO_BOTTOM - $y) / self::DESC_LINE_H);
        if ($description === '' || $visible < 1) {
            return;
        }

        $lines = Text_Width::wrap(str_replace(array("\r", "\n"), ' ', $description), self::TEXT_SIZE, self::INFO_W, self::DESC_MAX_LINES);
        $this->desc_max_top = max(0, count($lines) - $visible);
        $this->desc_top = min($this->desc_top, $this->desc_max_top);

        $children = array();
        foreach ($lines as $i => $line) {
            $children[] = self::make_label($line, 0, $i * self::DESC_LINE_H, self::INFO_W, self::TEXT_COLOR);
        }

        $this->desc_height = count($lines) * self::DESC_LINE_H;
        $this->desc_page = $visible;
        $inner = GComps_Factory::get_panel_def('desc_lines', $this->get_desc_lines_geom(), null, $children);
        $defs[] = GComps_Factory::get_panel_def('desc',
            GComp_Geom::place_top_left(self::INFO_W, $visible * self::DESC_LINE_H, self::INFO_X, $y), null, array($inner));

        if ($this->desc_max_top > 0) {
            $defs[] = GComps_Factory::get_rect_def(GComp_Geom::place_top_left(self::INFO_W, 2, self::INFO_X, self::INFO_BOTTOM + 10), null, self::LINE_COLOR);
            $defs[] = GComps_Factory::get_image_def(GComp_Geom::place_top_left(114, 50, self::INFO_X, self::HINT_Y), null, self::SCROLL_KEYS_URL);
            $defs[] = self::make_label(TR::load('scroll_page'), self::INFO_X + 124, self::HINT_Y + 2, 600, self::TEXT_COLOR);
        }
    }

    /**
     * Height of the description, see add_description_defs()
     *
     * @var int
     */
    protected $desc_height = 0;

    /**
     * Lines of the description in a page
     *
     * @var int
     */
    protected $desc_page = 1;

    /**
     * @return int
     */
    protected function get_desc_page()
    {
        return max(1, $this->desc_page - 1);
    }

    /**
     * @return array
     */
    protected function get_desc_lines_geom()
    {
        return GComp_Geom::place_top_left(self::INFO_W, $this->desc_height, 0, -$this->desc_top * self::DESC_LINE_H);
    }

    /**
     * @param array $defs
     * @param string $left
     * @param string $left_color
     * @param string $right
     * @param int $y
     * @param int $left_dx
     * @return int the next line
     */
    protected static function add_left_right_line(&$defs, $left, $left_color, $right, $y, $left_dx = 0)
    {
        $right_width = $right === '' ? 0 : Text_Width::get($right, self::TEXT_SIZE);
        if ($right !== '') {
            $defs[] = self::make_label($right, self::INFO_X + self::INFO_W - $right_width, $y, $right_width, self::TEXT_COLOR);
        }

        if ($left !== '') {
            $defs[] = self::make_label($left, self::INFO_X + $left_dx, $y, self::INFO_W - $left_dx - $right_width - 20, $left_color);
        }

        return $y + self::LINE_H;
    }

    /**
     * One line of the same font size, the label cuts a long text with an ellipsis
     *
     * @param string $text
     * @param int $x
     * @param int $y
     * @param int $width
     * @param string $color
     * @param int $font_size
     * @return array
     */
    protected static function make_label($text, $x, $y, $width, $color, $font_size = self::TEXT_SIZE)
    {
        return GComps_Factory::label(GComp_Geom::place_top_left($width, $font_size + 12, $x, $y), null,
            $text, 1, $color, $font_size, null, array('fit' => GCOMP_TEXT_FIT_APPEND_ELLIPSIS));
    }
}
