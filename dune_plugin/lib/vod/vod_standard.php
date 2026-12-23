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

require_once 'abstract_vod.php';
require_once 'movie.php';

require_once 'lib/default_dune_plugin.php';
require_once 'lib/history_item.php';
require_once 'lib/perf_collector.php';

require_once 'screens_vod/starnet_vod_search_screen.php';
require_once 'screens_vod/starnet_vod_filter_screen.php';
require_once 'screens_vod/starnet_vod_category_list_screen.php';
require_once 'screens_vod/starnet_vod_list_screen.php';
require_once 'screens_vod/starnet_vod_movie_screen.php';
require_once 'screens_vod/starnet_vod_seasons_list_screen.php';
require_once 'screens_vod/starnet_vod_series_list_screen.php';
require_once 'screens_vod/starnet_vod_favorites_screen.php';
require_once 'screens_vod/starnet_vod_history_screen.php';
require_once 'screens_vod/starnet_vod_movie_list_screen.php';
require_once 'screens_vod/starnet_vod_catalog_screen.php';
require_once 'screens_vod/starnet_vod_movie_card_screen.php';

///////////////////////////////////////////////////////////////////////////

/**
 * Returns entire VOD in one m3u file
 * internal support filter, search
 */
class vod_standard extends Abstract_Vod
{
    /**
     * @var Default_Dune_Plugin
     */
    protected $plugin;

    /**
     * @var api_default
     */
    protected $provider;

    /**
     * Playlist of this VOD, see Vod_Context
     *
     * @var string
     */
    protected $playlist_id;

    /**
     * @var array|false
     */
    protected $vod_items;

    /**
     * @template Group
     * @var Hashed_Array<string, Group>
     */
    protected $special_groups;

    /**
     * @var array
     */
    protected $vod_filters = array();

    /**
     * @var array
     */
    protected $filter_types = array();

    /**
     * @var Vod_Category[]
     */
    protected $category_index;

    /**
     * @var string|null base name of the cached m3u playlist and db the categories were built from
     */
    protected $vod_cache_base;

    /**
     * @var string
     */
    protected $vod_parser;

    /**
     * @var M3uParser
     */
    protected $vod_m3u_parser;

    /**
     * @var array|null array(keyword, Short_Movie[]) fetched by prefetchSearchList()
     */
    protected $prefetched_search;

    /**
     * @var array movie id => true, movies already returned by getSearchResults() since the search start
     */
    protected $search_movie_ids = array();

    /**
     * @var array json encoded search => the chosen search string, 'title' or 'original_title' if nothing is found by the title
     */
    protected $search_keywords = array();

    /**
     * Who positioned the search paging of this library last: the merged search sets its own mark after it
     * restarts the paging, any other restart (try_reset_pages()) clears it. The merged search then knows that
     * its next page is not the one it expects.
     *
     * @var string|null
     */
    public $search_owner = null;

    /**
     * @param Default_Dune_Plugin $plugin
     */
    public function __construct(Default_Dune_Plugin $plugin)
    {
        $this->plugin = $plugin;
        $this->special_groups = new Hashed_Array();
        $this->vod_m3u_parser = new M3uParser();
    }

    /**
     * @param string $playlist_id
     * @return void
     */
    public function set_playlist_id($playlist_id)
    {
        $this->playlist_id = $playlist_id;
    }

    /**
     * @return string
     */
    public function get_playlist_id()
    {
        return $this->playlist_id;
    }

    /**
     * @return api_default|null null for a VOD playlist
     */
    public function get_provider()
    {
        return $this->provider;
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * @param api_default|null $provider
     * @return bool
     */
    public function init_vod($provider)
    {
        $this->provider = $provider;
        if ($this->provider) {
            if (!$provider->hasApiCommand(API_COMMAND_GET_VOD)) {
                return false;
            }
            $this->vod_parser = $this->provider->getConfigValue(CONFIG_VOD_PARSER);
        }

        $this->category_index = null;

        return true;
    }

    /**
     * @return void
     */
    public function init_vod_screens()
    {
        $this->special_groups->clear();

        // the VOD screens are shared by the media libraries of all playlists: a library that failed to load
        // must not unregister them, the libraries loaded before keep working ('Screen not found' otherwise)
        if (!$this->plugin->is_vod_enabled()) {
            return;
        }

        $this->plugin->destroy_screen(Starnet_Vod_Favorites_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_History_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Category_List_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Catalog_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Movie_List_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_List_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Movie_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Movie_Card_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Seasons_List_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Series_List_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Search_Screen::ID);
        $this->plugin->destroy_screen(Starnet_Vod_Filter_Screen::ID);

        $this->plugin->create_screen(new Starnet_Vod_Favorites_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_History_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Category_List_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Catalog_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Movie_List_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_List_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Movie_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Movie_Card_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Seasons_List_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Series_List_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Search_Screen($this->plugin));
        $this->plugin->create_screen(new Starnet_Vod_Filter_Screen($this->plugin));

        // Favorites category
        $special_group = array(
            COLUMN_GROUP_ID => VOD_FAV_GROUP_ID,
            COLUMN_TITLE => VOD_FAV_GROUP_CAPTION,
            COLUMN_ICON => VOD_FAV_GROUP_ICON,
            ACTION_ORDER_SUPPORT => true,
            ACTION_DISABLED => false
        );
        $this->special_groups->set(VOD_FAV_GROUP_ID, $special_group);

        // History channels category
        $special_group = array(
            COLUMN_GROUP_ID => VOD_HISTORY_GROUP_ID,
            COLUMN_TITLE => VOD_HISTORY_GROUP_CAPTION,
            COLUMN_ICON => VOD_HISTORY_GROUP_ICON,
            ACTION_ORDER_SUPPORT => false,
            ACTION_DISABLED => false,
        );
        $this->special_groups->set(VOD_HISTORY_GROUP_ID, $special_group);

        // List VOD
        $special_group = array(
            COLUMN_GROUP_ID => VOD_LIST_GROUP_ID,
            COLUMN_TITLE => VOD_LIST_GROUP_CAPTION,
            COLUMN_ICON => VOD_LIST_GROUP_ICON,
            ACTION_ORDER_SUPPORT => true,
            ACTION_DISABLED => false,
        );
        $this->special_groups->set(VOD_LIST_GROUP_ID, $special_group);

        // Search category
        $special_group = array(
            COLUMN_GROUP_ID => VOD_SEARCH_GROUP_ID,
            COLUMN_TITLE => VOD_SEARCH_GROUP_CAPTION,
            COLUMN_ICON => VOD_SEARCH_GROUP_ICON,
            ACTION_ORDER_SUPPORT => true,
            ACTION_DISABLED => false,
        );
        $this->special_groups->set(VOD_SEARCH_GROUP_ID, $special_group);

        // Filter category
        $special_group = array(
            COLUMN_GROUP_ID => VOD_FILTER_GROUP_ID,
            COLUMN_TITLE => VOD_FILTER_GROUP_CAPTION,
            COLUMN_ICON => VOD_FILTER_GROUP_ICON,
            ACTION_ORDER_SUPPORT => true,
            ACTION_DISABLED => empty($this->vod_filters),
        );
        $this->special_groups->set(VOD_FILTER_GROUP_ID, $special_group);
    }

    /**
     * @return Hashed_Array<string, array>
     */
    public function get_special_groups()
    {
        return $this->special_groups;
    }

    /**
     * @param string $id
     * @param bool $disable
     * @return void
     */
    public function toggle_special_group($id, $disable)
    {
        $group = $this->special_groups->get($id);
        $group[ACTION_DISABLED] = $disable;
        $this->special_groups->set($id, $group);
    }

    /**
     * @return Vod_Category[]
     */
    public function getCategoryIndex()
    {
        return $this->category_index;
    }

    /**
     * Category list modes the user can switch between from the category list popup menu
     * (mode id => caption). Empty if the VOD has a single category list.
     *
     * @return array
     */
    public function get_category_modes()
    {
        return array();
    }

    /**
     * @return string
     */
    public function get_category_mode()
    {
        return '';
    }

    /**
     * Select the category list mode, the categories are rebuilt on the next fetchVodCategories
     *
     * @param string $mode
     * @return void
     */
    public function set_category_mode($mode)
    {
    }

    /**
     * Categories as the user arranged them (Starnet_Vod_Categories_Screen): the categories of the arranged level
     * in the order of the user without the hidden ones. The full index (getCategoryIndex()) is not changed
     *
     * @return Vod_Category[]|null
     */
    public function get_shown_category_index()
    {
        $index = $this->category_index;
        $layout = $this->get_categories_layout();
        if (empty($index) || (empty($layout['order']) && empty($layout['hidden']))) {
            return $index;
        }

        $parent_id = $this->get_arranged_parent_id();
        if ($parent_id === null) {
            return $this->arrange_category_list($index, $layout);
        }

        if (!isset($index[$parent_id]) || !is_array($index[$parent_id]->get_sub_categories())) {
            return $index;
        }

        // the parent of the full index keeps its sub categories
        $parent = clone $index[$parent_id];
        $parent->set_sub_categories(array_values($this->arrange_category_list($parent->get_sub_categories(), $layout)));
        $index[$parent_id] = $parent;
        return $index;
    }

    /**
     * Categories the user arranges, in the order of the user, the hidden ones included
     *
     * @return array of array('key' => key of the layout, 'caption' => caption, 'hidden' => bool)
     */
    public function get_categories_layout_items()
    {
        $items = array();
        if (!$this->fetchVodCategories()) {
            return $items;
        }

        $by_key = $this->get_arranged_categories();
        if (empty($by_key)) {
            return $items;
        }

        $layout = $this->get_categories_layout();
        $hidden = array_flip($layout['hidden']);
        foreach ($this->arrange_layout_keys(array_map('strval', array_keys($by_key)), $layout['order']) as $key) {
            $items[] = array('key' => $key, 'caption' => $by_key[$key]->get_caption(),
                'icon' => $by_key[$key]->get_icon_path(), 'hidden' => isset($hidden[$key]));
        }

        return $items;
    }

    /**
     * The categories have some the user can arrange. The categories are loaded only if they are not yet
     * (a fresh php process), a popup menu does not ask the server each time
     *
     * @return bool
     */
    public function has_arranged_categories()
    {
        if (!isset($this->category_index) && !$this->fetchVodCategories()) {
            return false;
        }

        $categories = $this->get_arranged_categories();
        return !empty($categories);
    }

    /**
     * Stores the arrangement of the categories of the current category list variant, empty arrays restore the order
     * of the server
     *
     * @param string[] $order keys of the layout of all arranged categories
     * @param string[] $hidden keys of the layout of the hidden categories
     * @return void
     */
    public function store_categories_layout($order, $hidden)
    {
        $value = '';
        if (!empty($order) || !empty($hidden)) {
            $value = json_encode(array('order' => array_values($order), 'hidden' => array_values($hidden)));
        }

        $this->plugin->set_vod_setting($this->get_categories_layout_setting_name(), $value);
    }

    /**
     * The loaded categories of the arranged level without the fixed ones, in the order of the server
     *
     * @return Vod_Category[] key of the layout => category
     */
    protected function get_arranged_categories()
    {
        $parent_id = $this->get_arranged_parent_id();
        if ($parent_id === null) {
            $list = $this->category_index;
        } else if (isset($this->category_index[$parent_id])) {
            $list = $this->category_index[$parent_id]->get_sub_categories();
        } else {
            $list = null;
        }

        $result = array();
        foreach (is_array($list) ? $list : array() as $category) {
            if (!self::is_fixed_category($category)) {
                $result[$this->get_category_layout_key($category)] = $category;
            }
        }

        return $result;
    }

    /**
     * Id of the category whose sub categories the user arranges, null - the categories of the top level
     *
     * @return string|null
     */
    protected function get_arranged_parent_id()
    {
        return null;
    }

    /**
     * Key of the category in the stored arrangement: it must be the same on every load of the categories
     *
     * @param Vod_Category $category
     * @return string
     */
    protected function get_category_layout_key($category)
    {
        return (string)$category->get_id();
    }

    /**
     * The arrangement is kept per category list variant: the category mode and the provider m3u vod playlist give
     * other categories
     *
     * @return string
     */
    protected function get_categories_layout_setting_name()
    {
        $variant = (string)$this->get_category_mode();
        if (!is_null($this->provider) && Default_Dune_Plugin::is_provider_m3u_vod($this->provider)) {
            $variant .= '|' . $this->provider->GetPlaylistVodId();
        }

        return PARAM_VOD_CATEGORIES_LAYOUT . ($variant === '' ? '' : "_$variant");
    }

    /**
     * @return array array('order' => string[], 'hidden' => string[])
     */
    protected function get_categories_layout()
    {
        $layout = json_decode((string)$this->plugin->get_vod_setting($this->get_categories_layout_setting_name(), ''), true);
        $result = array('order' => array(), 'hidden' => array());
        foreach ($result as $name => $value) {
            if (isset($layout[$name]) && is_array($layout[$name])) {
                $result[$name] = array_map('strval', $layout[$name]);
            }
        }

        return $result;
    }

    /**
     * 'All movies' and the like are not arranged, they stay first
     *
     * @param Vod_Category $category
     * @return bool
     */
    protected static function is_fixed_category($category)
    {
        $id = $category->get_id();
        return $id === Vod_Category::FLAG_ALL_MOVIES
            || $id === Vod_Category::FLAG_ALL_SERIALS
            || $id === Vod_Category::FLAG_SEARCH
            || $id === Vod_Category::FLAG_FILTER;
    }

    /**
     * The keys in the order of the user, the categories that are new since then follow in the order of the server
     *
     * @param string[] $keys keys of the layout in the order of the server
     * @param string[] $order
     * @return string[]
     */
    protected function arrange_layout_keys($keys, $order)
    {
        $rest = array_flip($keys);
        $result = array();
        foreach ($order as $key) {
            if (isset($rest[$key])) {
                $result[] = $key;
                unset($rest[$key]);
            }
        }

        foreach ($keys as $key) {
            if (isset($rest[$key])) {
                $result[] = $key;
            }
        }

        return $result;
    }

    /**
     * The fixed categories first, then the others in the order of the user without the hidden ones.
     * The keys of the list are kept
     *
     * @param Vod_Category[] $categories
     * @param array $layout see get_categories_layout()
     * @return Vod_Category[]
     */
    protected function arrange_category_list($categories, $layout)
    {
        $result = array();
        $by_key = array();
        foreach ($categories as $list_key => $category) {
            if (self::is_fixed_category($category)) {
                $result[$list_key] = $category;
            } else {
                $by_key[$this->get_category_layout_key($category)] = array($list_key, $category);
            }
        }

        $hidden = array_flip($layout['hidden']);
        foreach ($this->arrange_layout_keys(array_map('strval', array_keys($by_key)), $layout['order']) as $key) {
            if (!isset($hidden[$key])) {
                $result[$by_key[$key][0]] = $by_key[$key][1];
            }
        }

        return $result;
    }

    /**
     * The media library could not be loaded because the user has to authorize it first (a one-time code and the like):
     * the action that asks for it, shown instead of the load error. Null if no authorization is needed.
     *
     * @param array|null $post_action run when the authorization succeeded (the library is opened again and the like)
     * @return array|null
     */
    public function get_auth_action($post_action = null)
    {
        return null;
    }

    /**
     * @param string $movie_id
     * @return Movie|null
     */
    public function TryLoadMovie($movie_id)
    {
        hd_debug_print(null, true);
        hd_debug_print($movie_id);

        if (empty($movie_id)) {
            hd_debug_print('Movie ID is empty!');
            return null;
        }

        if ($movie_id === VOD_LIST_GROUP_ID) {
            $movie = new Movie($movie_id, $this->plugin);
            $title = TR::t('movie_list');
            $movie->set_data(
                $title,     // caption,
                '',         // caption_original,
                '',         // description,
                VOD_LIST_GROUP_ICON, // poster_url,
                '',         // length,
                '',         // year,
                '',         // director,
                '',         // scenario,
                '',         // actors,
                '',         // genres,
                '',         // rate_imdb,
                '',         // rate_kinopoisk,
                '',         // rate_mpaa,
                ''          // country,
            );

            $movie->add_series_data(new Movie_Series($movie_id, $title, new Movie_Playback_Url('')));
            return $movie;
        }

        // the VOD playlist database is opened with the categories,
        // a fresh php process (auto resume) has not opened it yet
        if (!isset($this->category_index) && !$this->fetchVodCategories()) {
            hd_debug_print("failed to load VOD playlist for movie: $movie_id");
            return null;
        }

        $entry = $this->getVod($movie_id);
        if (empty($entry)) {
            hd_debug_print('Movie not found');
            $movie = null;
        } else {
            $logo = $entry[COLUMN_ICON];
            $title = $entry[COLUMN_TITLE];
            $category = $entry[COLUMN_GROUP_ID];
            $url = $entry[COLUMN_PATH];
            $description = $entry[COLUMN_DESC];
            $title_orig = '';
            $country = '';
            $year = '';
            $rating = '';
            $age = '';

            /** @var array $m */
            if (!empty($this->vod_parser) && preg_match($this->vod_parser, $title, $m)) {
                $title = isset($m['title']) && $m['title'] !== '' ? self::trim_title($m['title']) : $title;
                $title_orig = self::trim_title(safe_get_value($m, 'title_orig', ''));
                $country = self::trim_title(safe_get_value($m, 'country', ''));
                $year = safe_get_value($m, 'year', '');
                // the imdb rating group can be named 'imdb' or 'rating'
                if (isset($m['imdb']) && $m['imdb'] !== '') {
                    $rating = self::trim_title($m['imdb']);
                } else if (isset($m['rating']) && $m['rating'] !== '') {
                    $rating = self::trim_title($m['rating']);
                }
                $age = self::trim_title(safe_get_value($m, 'age', ''));
            }

            $movie = new Movie($movie_id, $this->plugin);
            $movie->set_data(
                $title,         // caption,
                $title_orig,    // caption_original,
                $description,   // description,
                $logo,          // poster_url,
                '',             // length,
                $year,          // year,
                '',             // director,
                '',             // scenario,
                '',             // actors,
                $category,      // genres,
                $rating,        // rate_imdb,
                '',             // rate_kinopoisk,
                $age,           // rate_mpaa,
                $country        // country,
            );

            $movie->add_series_data(new Movie_Series($movie_id, $title, new Movie_Playback_Url($url)));
        }

        return $movie;
    }

    /**
     * Trims a title parsed by the vod pattern, playlists can have non-breaking spaces around the separators
     *
     * @param string $title
     * @return string
     */
    protected static function trim_title($title)
    {
        return trim(str_replace("\xC2\xA0", ' ', $title));
    }

    /**
     * The movie keeps the playlist of this VOD: its playback events write the history of this playlist
     *
     * @inheritDoc
     */
    public function set_cached_movie(Movie $movie)
    {
        $movie->playlist_id = $this->playlist_id;
        parent::set_cached_movie($movie);
    }

    /**
     * @inheritDoc
     */
    public function get_vod_stream_url($playback_url, $plugin_cookies)
    {
        return null;
    }

    /**
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    public function vod_player_exec($user_input, &$plugin_cookies)
    {
        $selected_media_url = MediaURL::decode($user_input->selected_media_url);
        $vod_info = $this->get_vod_info($selected_media_url);

        if (!isset($user_input->external)) {
            return Action_Factory::vod_play($vod_info);
        }

        if (!isset($vod_info[PluginVodInfo::initial_series_ndx], $vod_info[PluginVodInfo::series][$vod_info[PluginVodInfo::initial_series_ndx]])) {
            return null;
        }

        $series = $vod_info[PluginVodInfo::series][$vod_info[PluginVodInfo::initial_series_ndx]];
        $url = $series[PluginVodSeriesInfo::playback_url];

        if (!$series[PluginVodSeriesInfo::playback_url_is_stream_url]) {
            $url = $this->get_vod_stream_url($url, $plugin_cookies);
        }

        start_external_player(strip_dune_params(strip_ts($url)));
        return null;
    }

    /**
     * @return bool
     */
    public function fetchVodCategories()
    {
        hd_debug_print(null, true);

        // another provider vod playlist selected - its categories come from another cache
        if (isset($this->category_index)
            && ($this->vod_cache_base === null
                || $this->vod_cache_base === $this->plugin->get_vod_cache_filepath($this->playlist_id, $this->provider))) {
            return true;
        }

        if (!$this->init_vod_m3u_playlist()) {
            hd_debug_print('VOD not available');
            return false;
        }

        $this->category_index = array();

        // all movies must be first
        $all_count = $this->getVodCount('');
        $category = new Vod_Category(Vod_Category::FLAG_ALL_MOVIES, TR::t('vod_screen_all_movies__1', " ($all_count)"));
        $this->category_index[Vod_Category::FLAG_ALL_MOVIES] = $category;

        $category_count = 0;
        foreach ($this->getVodGroups() as $group) {
            $count = $this->getVodCount($group);
            if ($count === 0) continue;

            ++$category_count;
            $this->category_index[$group] = new Vod_Category($group, "$group ($count)");
        }

        // Cleanup VOD play list if movie not exist
        foreach ($this->plugin->get_channels_order(VOD_LIST_GROUP_ID) as $movie_id) {
            $movie = $this->get_loaded_movie($movie_id);
            if (is_null($movie)) {
                $this->plugin->change_channels_order(VOD_LIST_GROUP_ID, $movie_id, true);
            }
        }

        hd_debug_print("Categories read: $category_count");
        hd_debug_print("Total movies: $all_count");
        hd_print_separator();

        return true;
    }

    /**
     * @param string $query_id
     * @return array
     */
    public function getMovieList($query_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("getMovieList: $query_id");

        // the VOD playlist database is opened with the categories, a fresh php process (the plugin server was
        // restarted while a movie list or the search history stayed open) has not opened it yet
        if (!isset($this->category_index) && !$this->fetchVodCategories()) {
            hd_debug_print('failed to load VOD playlist');
            return array();
        }

        $movies = array();

        $page_idx = $this->get_current_page_index($query_id);
        if ($page_idx < 0) {
            return $movies;
        }

        // the categories have no sub categories, the query is a playlist group that can have any characters
        $group_id = $query_id === Vod_Category::FLAG_ALL_MOVIES ? '' : $query_id;
        $max = $this->getVodCount($group_id);
        $ubound = min($max, $page_idx + 50);
        if ($ubound <= $page_idx) {
            return $movies;
        }

        hd_debug_print("Read from: $page_idx to $ubound");
        $entries = $this->getVodEntries($group_id, $page_idx, $ubound - $page_idx);

        $pos = $page_idx;
        foreach ($entries as $entry) {
            ++$pos;

            $title = $entry[COLUMN_TITLE];
            /** @var array $m */
            if (!empty($this->vod_parser) && preg_match($this->vod_parser, $title, $m)) {
                $title = self::trim_title(safe_get_value($m, 'title', $title));
                $title_orig = self::trim_title(safe_get_value($m, 'title_orig', ''));
                if (!empty($title_orig)) {
                    $title = "$title ($title_orig)";
                }
            }
            $title = self::trim_title($title);

            $movies[] = new Short_Movie($entry[COLUMN_HASH], $title, $entry[COLUMN_ICON], $title);
        }

        $this->shift_next_page_index($query_id, $pos - $page_idx);

        return $movies;
    }

    /**
     * @param string $keyword
     * @return array
     */
    public function getSearchList($keyword)
    {
        hd_debug_print(null, true);
        hd_debug_print("getSearchList: $keyword");

        // the VOD playlist database is opened with the categories, a fresh php process (the plugin server was
        // restarted while a movie list or the search history stayed open) has not opened it yet
        if (!isset($this->category_index) && !$this->fetchVodCategories()) {
            hd_debug_print('failed to load VOD playlist');
            return array();
        }

        $perf = new Perf_Collector();
        $perf->reset('start');

        $movies = array();
        $keyword = utf8_encode(mb_strtolower($keyword, 'UTF-8'));

        foreach ($this->getVodEntries('') as $entry) {
            $title = $entry[COLUMN_TITLE];
            if (empty($title)) continue;

            $search_in = utf8_encode(mb_strtolower($title, 'UTF-8'));
            if (strpos($search_in, $keyword) === false) continue;

            /** @var array $m */
            if (!empty($this->vod_parser) && preg_match($this->vod_parser, $title, $m)) {
                $title = self::trim_title(safe_get_value($m, 'title', $title));
                $title_orig = self::trim_title(safe_get_value($m, 'title_orig', ''));
                if (!empty($title_orig)) {
                    $title = "$title ($title_orig)";
                }
            }

            $poster_url = $entry[COLUMN_ICON];
            hd_debug_print("Found movie '$title', poster url: '$poster_url'", true);
            $movies[] = new Short_Movie($entry[COLUMN_HASH], $title, $poster_url);
        }

        $perf->setLabel('end');
        $report = $perf->getFullReport();

        hd_debug_print('Movies found: ' . count($movies));
        hd_debug_print("Search time: {$report[Perf_Collector::TIME]} secs");

        return $movies;
    }

    /**
     * Runs the search from the first page before its folder is opened, to know
     * whether there is only one movie to show. The result is kept for the movie
     * list so the provider is not asked twice.
     *
     * @param string $keyword plain string or json encoded array, see getSearchResults()
     * @return Short_Movie[]
     */
    public function prefetchSearchList($keyword)
    {
        $this->reset_movie_counter();
        $this->try_reset_pages();
        $movies = $this->getSearchResults($keyword);
        $this->prefetched_search = array($keyword, $movies);

        return $movies;
    }

    /**
     * @inheritDoc
     */
    public function try_reset_pages()
    {
        if ($this->is_entered) {
            $this->search_movie_ids = array();
            $this->search_keywords = array();
            $this->search_owner = null;
        }

        parent::try_reset_pages();
    }

    /**
     * Next part of the search. The keyword can be a json encoded array (external search from
     * the Play in apps plugin): the movies are searched by 'title', by 'original_title' only if nothing
     * is found by the title. Movies already returned since the search start are skipped.
     * A plain keyword is searched as is.
     *
     * @param string $keyword
     * @return Short_Movie[]
     */
    public function getSearchResults($keyword)
    {
        $keywords = self::decode_search_keywords($keyword);
        if (empty($keywords)) {
            return array();
        }

        if (count($keywords) < 2) {
            // a plain keyword goes through the duplicate check too: the m3u search has no paging and returns
            // the whole result on every call, the classic list asked for the next part forever
            $found = $this->getSearchList($keywords[0]);
        } else if (isset($this->search_keywords[$keyword])) {
            // next part of the chosen search
            $found = $this->getSearchList($this->search_keywords[$keyword]);
        } else {
            $this->search_keywords[$keyword] = $keywords[0];
            $found = $this->getSearchList($keywords[0]);
            if (empty($found)) {
                hd_debug_print("Nothing found by title, search by original title: $keywords[1]");
                $this->search_keywords[$keyword] = $keywords[1];
                $found = $this->getSearchList($keywords[1]);
            }
        }

        if (!is_array($found)) {
            return array();
        }

        // a part of duplicates only ends the list: a provider without the search paging
        // returns the whole result on every call, a repeat would never end
        $movies = array();
        foreach ($found as $movie) {
            if (isset($this->search_movie_ids[$movie->id])) continue;

            $this->search_movie_ids[$movie->id] = true;
            $movies[] = $movie;
        }

        return $movies;
    }

    /**
     * Search strings: a plain string as is, or 'title' and 'original_title' of a json encoded array
     *
     * @param string $keyword
     * @return string[]
     */
    public static function decode_search_keywords($keyword)
    {
        $data = json_decode($keyword, true);
        if (!is_array($data)) {
            return array($keyword);
        }

        $keywords = array();
        foreach (array('title', 'original_title') as $key) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                $value = trim((string)$data[$key]);
                if ($value !== '' && !in_array($value, $keywords, true)) {
                    $keywords[] = $value;
                }
            }
        }

        return $keywords;
    }

    /**
     * @param string $keyword
     * @return bool
     */
    public function hasPrefetchedSearchList($keyword)
    {
        return !is_null($this->prefetched_search) && $this->prefetched_search[0] === $keyword;
    }

    /**
     * Returns the prefetched search result once
     *
     * @param string $keyword
     * @return Short_Movie[]|null
     */
    public function takePrefetchedSearchList($keyword)
    {
        if (!$this->hasPrefetchedSearchList($keyword)) {
            return null;
        }

        $movies = $this->prefetched_search[1];
        $this->prefetched_search = null;
        return $movies;
    }

    /**
     * @param string $query_id
     * @return array
     */
    public function getFilterList($query_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("getFilterList: $query_id");
        return array();
    }

    /**
     * @param Starnet_Vod_Filter_Screen $parent
     * @param int $initial id of the edited filter, -1 - a new one
     * @param array|null $add_params params of the apply action: the VOD context and the dialog below it
     * @return array|null
     */
    public function AddFilterUI($parent, $initial = -1, $add_params = null)
    {
        if (empty($this->vod_filters)) {
            return null;
        }

        $params = array();

        hd_debug_print("Initial index: $initial");
        $added = false;
        if ($initial !== -1) {
            $user_filter = $this->plugin->get_settings_value(VOD_FILTER_LIST, $initial);
        } else {
            $user_filter = '';
        }

        $defs = array();
        Control_Factory::add_vgap($defs, 20);

        foreach ($this->vod_filters as $name) {
            $filter = $this->get_filter_type($name);
            if ($filter === null) {
                hd_debug_print("no filters with '$name'");
                continue;
            }

            hd_debug_print("filter: $name : " . json_format_unescaped($filter), true);

            // fill get value from already set user filter
            $user_value = null;
            if (!empty($user_filter)) {
                $pairs = explode(',', $user_filter);
                $prefix = $name . ':';
                $prefix_len = strlen($prefix);
                foreach ($pairs as $pair) {
                    if (strncmp($pair, $prefix, $prefix_len) === 0 && isset($pair[$prefix_len])) {
                        $user_value = substr($pair, $prefix_len);
                        break;
                    }
                }
            }

            if (isset($filter['text'])) {
                $initial_value = isset($user_value) ? $user_value : '';
                Control_Factory::add_text_field($defs, $parent, $name, $filter['title'],
                    $initial_value, true, false, false, false, Control_Factory::DLG_CONTROLS_WIDTH);
                Control_Factory::add_vgap($defs, 20);
                $added = true;
            }

            if (!empty($filter['values'])) {
                // the combobox initial value is the key of the selected value
                $item_key = -1;
                if (isset($user_value)) {
                    if (isset($filter['values'][$user_value])) {
                        // the compiled filter stores the raw key of the selected value
                        $item_key = $user_value;
                    } else {
                        // legacy: the filter was saved with the translated display value
                        $item_key = array_search($user_value, $filter['values']);
                        if ($item_key === false) {
                            $item_key = -1;
                        }
                    }
                }

                Control_Factory::add_combobox($defs, $parent, $name, $filter['title'],
                    $item_key, $filter['values'], Control_Factory::DLG_CONTROLS_WIDTH, $params);
                Control_Factory::add_vgap($defs, 20);
                $added = true;
            }
        }

        if (!$added) {
            return null;
        }

        $apply_params = is_array($add_params) ? $add_params : array();
        $apply_params[ACTION_ITEMS_EDIT] = $initial;
        Control_Factory::add_close_dialog_and_apply_button($defs, $parent, ACTION_RUN_FILTER, TR::t('ok'), $apply_params);
        Control_Factory::add_cancel_button($defs);
        Control_Factory::add_vgap($defs, 10);
        return Action_Factory::show_dialog($defs, TR::t('filter'));
    }

    /**
     * @param array $filter_types
     * @return void
     */
    public function set_filter_types($filter_types)
    {
        $this->filter_types = $filter_types;
    }

    /**
     * @param string $name
     * @return mixed|null
     */
    public function get_filter_type($name)
    {
        return isset($this->filter_types[$name]) ? $this->filter_types[$name] : null;
    }

    /**
     * @param object $user_input
     * @return string
     */
    public function CompileSaveFilterItem($user_input)
    {
        hd_debug_print(null, true);
        dump_input_handler($user_input);

        if (empty($this->vod_filters)) {
            return '';
        }

        $compiled_string = "";
        foreach ($this->vod_filters as $name) {
            $filter = $this->get_filter_type($name);
            if ($filter === null) continue;

            if (!isset($user_input->{$name})) continue;

            $value = (string)$user_input->{$name};
            $add_text = '';
            if (isset($filter['text'])) {
                $add_text = $value;
            } else if (!empty($filter['values']) && $value !== '-1' && isset($filter['values'][$value])) {
                // the combobox returns the key of the selected value, the compiled string
                // stores this raw key, not the translated display value
                $add_text = $value;
            }

            if ($add_text === '') {
                continue;
            }

            if (!empty($compiled_string)) {
                $compiled_string .= ",";
            }

            $compiled_string .= $name . ":" . $add_text;
        }

        return $compiled_string;
    }

    /**
     * get indexes count for selected group
     *
     * @param string $group_id
     * @return int
     */
    public function getVodCount($group_id)
    {
        if (empty($group_id)) {
            $query = sprintf(Sql_Wrapper::SELECT_COUNT, M3uParser::VOD_TABLE);
        } else {
            $query = sprintf(Sql_Wrapper::SELECT_COUNT_WHERE, M3uParser::VOD_TABLE, COLUMN_GROUP_ID, Sql_Wrapper::sql_quote($group_id));
        }

        return (int)$this->plugin->safe_sql_vod(SQL_QUERY_VALUE, $query);
    }

    /**
     * get indexes count for selected group
     *
     * @param string $group_id
     * @param int $from
     * @param int $limit
     * @return array
     */
    public function getVodEntries($group_id, $from = 0, $limit = 0)
    {
        $query = sprintf("SELECT * FROM %s", M3uParser::VOD_TABLE);
        if (!empty($group_id)) {
            $query = sprintf("%s WHERE %s=%s", $query, COLUMN_GROUP_ID, Sql_Wrapper::sql_quote($group_id));
        }
        if ($limit > 0) {
            $query = sprintf("%s LIMIT %s, %s;", $query, $from, $limit);
        }
        return $this->plugin->safe_sql_vod(SQL_FETCH_ARRAY, $query);
    }

    /**
     * get groups
     *
     * @return array
     */
    public function getVodGroups()
    {
        $query = sprintf("SELECT DISTINCT %s FROM %s;", COLUMN_GROUP_ID, M3uParser::VOD_TABLE);
        return $this->plugin->safe_sql_vod(SQL_FETCH_ARRAY, $query, COLUMN_GROUP_ID);
    }

    /**
     * get entry by idx
     *
     * @param string $hash
     * @return array
     */
    public function getVod($hash)
    {
        $query = sprintf(Sql_Wrapper::SELECT_ALL_WHERE, M3uParser::VOD_TABLE, COLUMN_HASH, Sql_Wrapper::sql_quote($hash));
        return $this->plugin->safe_sql_vod(SQL_QUERY_VALUE, $query, true);
    }

    /**
     * @param string $query_id
     * @return array
     */
    protected function get_filter_params($query_id)
    {
        $filter_params = array();
        foreach (explode(',', $query_id) as $pair) {
            // country:USA, genre:action, year:2024
            /** @var array $m */
            if (!preg_match("/^([^:]+):(.+)$/", $pair, $m)) continue;

            $filter = $this->get_filter_type($m[1]);
            if ($filter === null) continue;

            if (isset($filter['text'])) {
                // the value is typed in
                $filter_params[$m[1]] = $m[2];
            } else if (!empty($filter['values'])) {
                // the compiled string stores the raw key of the selected value
                if (isset($filter['values'][$m[2]]) && $m[2] !== '-1') {
                    $filter_params[$m[1]] = $m[2];
                } else {
                    // legacy: the filter was saved with the translated display value
                    $item_key = array_search($m[2], $filter['values']);
                    if ($item_key !== false && $item_key !== -1) {
                        $filter_params[$m[1]] = $item_key;
                    }
                }
            }
        }
        return $filter_params;
    }

    /**
     * Short movies of the 'data' list of a provider response: id, name, poster, year, country, rating
     * and genres as a list of titles. Entries without name are skipped
     *
     * @param array $json
     * @return Short_Movie[]
     */
    protected function make_data_short_movies($json)
    {
        $movies = array();
        foreach (safe_get_value($json, 'data', array()) as $entry) {
            $name = safe_get_value($entry, 'name');
            if (empty($name)) continue;

            $genres = array();
            foreach (safe_get_value($entry, 'genres', array()) as $genre) {
                $genres[] = safe_get_value($genre, 'title');
            }

            $movie = new Short_Movie(
                safe_get_value($entry, 'id'),
                $name,
                safe_get_value($entry, 'poster'),
                Short_Movie::make_info(
                    $name,
                    safe_get_value($entry, 'year'),
                    safe_get_value($entry, 'country'),
                    implode(', ', $genres),
                    safe_get_value($entry, 'rating'))
            );
            // this library, not the selected one: another context may be selected while it runs
            $this->set_cached_short_movie($movie);
            $movies[] = $movie;
        }

        return $movies;
    }

    /**
     * Filter parameters as the 'features_hash' of the provider: key-value pairs joined by '_',
     * a single year becomes a range. The 'source' parameter is not a feature, it selects the query.
     *
     * @param array $filter_params see get_filter_params()
     * @param string $query_id API_ACTION_MOVIE or the selected source
     * @return string
     */
    protected function make_features_hash($filter_params, &$query_id)
    {
        $param_str = '';
        $query_id = API_ACTION_MOVIE;
        foreach ($filter_params as $key => $value) {
            if ($key === 'source') {
                $query_id = $value;
                continue;
            }

            if ($key === 'year' && !empty($value)) {
                $values = explode('-', $value);
                if (count($values) === 1) {
                    $value = "$value-$value";
                }
            }

            if (!empty($param_str)) {
                $param_str .= "_";
            }

            $param_str .= "$key-$value";
        }

        return $param_str;
    }

    /**
     * Initialize and parse selected playlist
     *
     * @return bool
     */
    protected function init_vod_m3u_playlist()
    {
        hd_debug_print(null, true);

        $playlist_id = $this->playlist_id;
        if (!$this->plugin->is_playlist_entry_exist($playlist_id)) {
            hd_debug_print('Playlist not defined');
            return false;
        }

        $params = $this->plugin->get_playlist_parameters($playlist_id);
        $type = safe_get_value($params, PARAM_TYPE);
        $pl_type = safe_get_value($params, PARAM_PLAYLIST_TYPE);

        if ($type === PARAM_PROVIDER) {
            $provider = $this->provider;
            if (is_null($provider)) {
                hd_debug_print('Unknown provider');
                return false;
            }

            if (!$provider->hasApiCommand(API_COMMAND_GET_VOD)) {
                hd_debug_print('Failed to get VOD playlist from provider');
                return false;
            }
        } else if ($pl_type !== CONTROL_PLAYLIST_VOD) {
            hd_debug_print('Playlist is not VOD type');
            return false;
        }

        $base_name = $this->plugin->get_vod_cache_filepath($playlist_id, $this->provider);
        $this->vod_cache_base = $base_name;
        $m3u_file = "$base_name.m3u8";
        $db_file = "$base_name.db";
        $db = new Sql_Wrapper($db_file);
        if (!$db->is_valid()) {
            $err = "Database $db_file is not valid!";
            hd_debug_print($err);
            return false;
        }
        $this->plugin->set_sql_vod($db);

        try {
            if ($this->plugin->is_vod_cache_expired($base_name)) {
                $uri = safe_get_value($params, PARAM_URI);
                if ($type === PARAM_PROVIDER) {
                    hd_debug_print('download provider vod');
                    if ($provider->execApiCommandFile(API_COMMAND_GET_VOD, $m3u_file) === false) {
                        $msg = TR::load('err_load_vod') . "\n" . Curl_Wrapper::get_error_summary();
                        throw new Exception($msg);
                    }
                } else if ($type === PARAM_FILE) {
                    if (empty($uri)) {
                        throw new Exception('Empty playlist path');
                    }

                    $file_path = Default_Dune_Plugin::get_playlist_file_path($params);
                    if ($file_path === false) {
                        throw new Exception(TR::load('err_mount') . " $uri");
                    }

                    hd_debug_print("m3u copy local file: $file_path to $m3u_file");
                    $res = copy($file_path, $m3u_file);
                    if ($res === false) {
                        $errors = get_last_php_error();
                        $msg = sprintf("%s\nm3u copy local file: %s to %s\nCopy error: %s\n%s",
                            TR::load('err_load_vod'), $uri, $m3u_file, $errors['type'], $errors['message']);
                        throw new Exception($msg);
                    }
                } else if ($type === PARAM_LINK || $type === PARAM_CONF) {
                    hd_debug_print("m3u download link: $uri");
                    if (empty($uri)) {
                        throw new Exception('Empty playlist url');
                    }

                    $curl_wrapper = $this->plugin->setup_curl($playlist_id);
                    $res = $curl_wrapper->download_file($uri, $m3u_file);
                    if ($res === false) {
                        $msg = TR::load('err_load_vod') . "\n" . Curl_Wrapper::get_error_summary();
                        throw new Exception($msg);
                    }
                } else {
                    throw new Exception('Unknown playlist type');
                }

                $playlist_file = file_get_contents($m3u_file);
                if (strpos($playlist_file, TAG_EXTM3U) === false && strpos($playlist_file, TAG_EXTINF) === false) {
                    $msg = sprintf("%s\nPlaylist is not a M3U file\n%s", TR::load('err_load_vod'), $playlist_file);
                    throw new Exception($msg);
                }

                $mtime = filemtime($m3u_file);
                hd_debug_print("Stored $m3u_file (timestamp: $mtime)");
                $this->vod_m3u_parser->setVodPlaylist($m3u_file);

                if ($this->vod_m3u_parser->parseVodPlaylist($db) === false) {
                    $msg = 'Parse VOD failed';
                    hd_debug_print($msg);
                    throw new Exception($msg);
                }
            }
        } catch (Exception $ex) {
            hd_debug_print('Unable to load VOD playlist');
            Dune_Last_Error::set_last_error(LAST_ERROR_VOD_LIST, $ex->getMessage());
            print_backtrace_exception($ex);
            safe_unlink($m3u_file);
            return false;
        }

        hd_debug_print('Init VOD playlist done!');
        return true;
    }
}
