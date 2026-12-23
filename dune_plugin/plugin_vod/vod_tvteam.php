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

require_once 'lib/vod/vod_standard.php';
require_once 'screens_vod/starnet_vod_auth_dialog.php';

/**
 * TeamPlay cinema (TV Team): own API of the TeamPlay apps.
 *
 * The cinema has its own authorization, the login and password of the playlist do not open it: a one-time 6-digit
 * code from the TeamPlay account is exchanged for an access token (1 hour) and a refresh token (30 days), both are
 * kept in the provider cookies. The access token is renewed by the refresh token, the code is asked again only when
 * there are no tokens or the server rejects the refresh token.
 *
 * The personal api (options, catalog, details, stream) needs the access token; the lists are paged by a cursor.
 * Movie ids are prefixed by the kind: 'm:' movie, 's:' series and collection (both have seasons).
 */
class vod_tvteam extends vod_standard
{
    const AUTH_EXCHANGE = '/v3/player/auth/exchange';
    const AUTH_REFRESH = '/v3/player/auth/refresh';

    const COOKIE_ACCESS_TOKEN = 'vod_access_token';
    const COOKIE_REFRESH_TOKEN = 'vod_refresh_token';

    // the refresh token lives 30 days if the server does not tell
    const REFRESH_TTL = 2592000;
    // playlist profile of the account the streams are requested for, the apps use the first one
    const SLOT = 0;

    // public mp4 of the trailers on the site, by the sha256 name the documents give
    const TRAILERS_PATH = '/vod-lab/assets/vod-trailers/';

    const MOVIE_PREFIX = 'm:';
    const SERIES_PREFIX = 's:';

    const CATEGORY_FEATURED = 'featured';
    const CATEGORY_MOVIE = 'movie';
    const CATEGORY_SERIES = 'series';
    const CATEGORY_COLLECTION = 'collection';
    const CATEGORY_GENRE = 'genre';

    /**
     * @var string scheme and host of the api: the images and the auth requests are relative to it
     */
    protected $site = '';

    /**
     * @var string language of the cinema: ru-RU, en-US, de-DE
     */
    protected $lang = 'ru-RU';

    /**
     * @var bool the library needs the one-time code: there are no tokens or the server rejected them
     */
    protected $auth_required = false;

    /**
     * @inheritDoc
     */
    public function init_vod($provider)
    {
        if (!parent::init_vod($provider)) {
            return false;
        }

        $api_url = $provider->getApiCommand(API_COMMAND_GET_VOD);
        $parts = parse_url($api_url);
        if (empty($parts['host'])) {
            hd_debug_print("Bad VOD api url: $api_url");
            return false;
        }

        $this->site = (isset($parts['scheme']) ? $parts['scheme'] : 'https') . '://' . $parts['host'];

        $languages = array('russian' => 'ru-RU', 'english' => 'en-US', 'german' => 'de-DE');
        $system = get_system_language();
        $this->lang = isset($languages[$system]) ? $languages[$system] : 'ru-RU';

        $this->vod_filters = array('kind', 'genre', 'country', 'order');
        return true;
    }

    /**
     * @inheritDoc
     */
    public function get_auth_action($post_action = null)
    {
        if (!$this->auth_required) {
            return null;
        }

        return Starnet_Vod_Auth_Dialog::make_action($this->playlist_id, $post_action);
    }

    /**
     * The one-time code is exchanged for the tokens
     *
     * @param string $code
     * @param string $error why the code is not accepted
     * @return bool
     */
    public function exchange_code($code, &$error)
    {
        hd_debug_print(null, true);

        $response = $this->auth_request(self::AUTH_EXCHANGE,
            array('code' => $code, 'deviceName' => 'Dune HD ' . get_product_id()));
        if ($response === false) {
            $error_code = self::get_response_error_code();
            hd_debug_print('code exchange failed: ' . Curl_Wrapper::get_http_code() . " $error_code");
            $error = ($error_code === 'invalid_code' || Curl_Wrapper::get_http_code() === 401)
                ? TR::load('vod_auth_code_rejected')
                : self::make_error_text();
            return false;
        }

        if (!$this->save_tokens(safe_get_value($response, 'data', array()))) {
            hd_debug_print('no tokens in the code exchange response');
            $error = TR::load('vod_auth_code_rejected');
            return false;
        }

        hd_debug_print('the media library is authorized');
        $this->category_index = null;
        Dune_Last_Error::clear_last_error(LAST_ERROR_VOD_LIST);
        return true;
    }

    /**
     * Only the genres are arranged by the user: the featured shelves follow the home screen of the service
     *
     * @inheritDoc
     */
    protected function get_arranged_parent_id()
    {
        return self::CATEGORY_GENRE;
    }

    /**
     * @inheritDoc
     */
    public function fetchVodCategories()
    {
        hd_debug_print(null, true);

        if (isset($this->category_index)) {
            return true;
        }

        $options = $this->api_request('/options?documents=1&locale=' . rawurlencode($this->lang), Curl_Wrapper::CACHE_RESPONSE);
        if ($options === false) {
            return false;
        }

        $this->category_index = array();

        // the featured shelves of the home screen
        $shelves = array();
        $category = new Vod_Category(self::CATEGORY_FEATURED, TR::t('vod_featured'));
        foreach ($this->get_home_rows($options) as $row) {
            $id = (string)safe_get_value($row, 'id');
            $title = safe_get_value($row, 'title');
            if ($id === '' || empty($title)) continue;

            $shelves[] = new Vod_Category($id, $title, $category);
        }

        if (!empty($shelves)) {
            $category->set_sub_categories($shelves);
            $this->category_index[self::CATEGORY_FEATURED] = $category;
        }

        $kinds = safe_get_value($options, 'kinds', array(self::CATEGORY_MOVIE, self::CATEGORY_SERIES));
        $kind_values = array(-1 => TR::t('no'));
        foreach (self::get_kind_captions() as $kind => $caption) {
            if (!in_array($kind, $kinds)) continue;

            $this->category_index[$kind] = new Vod_Category($kind, $caption);
            $kind_values[$kind] = $caption;
        }

        // genres: a sub category per genre, all kinds together
        $genre_values = array(-1 => TR::t('no'));
        $genres = array();
        $category = new Vod_Category(self::CATEGORY_GENRE, TR::t('genre'));
        foreach (safe_get_value($options, 'genres', array()) as $genre) {
            if (!is_string($genre) || $genre === '') continue;

            $genres[] = new Vod_Category($genre, $genre, $category);
            $genre_values[$genre] = $genre;
        }

        if (!empty($genres)) {
            $category->set_sub_categories($genres);
            $this->category_index[self::CATEGORY_GENRE] = $category;
        }

        $country_values = array(-1 => TR::t('no'));
        foreach (safe_get_value($options, 'countries', array()) as $country) {
            if (is_string($country) && $country !== '') {
                $country_values[$country] = $country;
            }
        }

        $this->set_filter_types(array(
            'kind' => array('title' => TR::t('category'), 'values' => $kind_values),
            'genre' => array('title' => TR::t('genre'), 'values' => $genre_values),
            'country' => array('title' => TR::t('country'), 'values' => $country_values),
            'order' => array('title' => TR::t('vod_order'), 'values' => array(
                -1 => TR::t('no'),
                'newest' => TR::t('vod_order_newest'),
                'oldest' => TR::t('vod_order_oldest'),
                'rating' => TR::t('vod_order_rating'),
                'popularity' => TR::t('vod_order_popularity'),
                'title' => TR::t('vod_order_title'),
            )),
        ));

        hd_debug_print('Categories read: ' . count($this->category_index));
        return true;
    }

    /**
     * @inheritDoc
     */
    public function getMovieList($query_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("getMovieList: $query_id");

        $cursor = $this->get_current_page_index($query_id);
        if ($cursor < 0) {
            return array();
        }

        // a sub category comes as 'parent_child', a genre or a shelf id can have '_' itself
        $pair = explode('_', $query_id, 2);
        if ($pair[0] === self::CATEGORY_FEATURED && isset($pair[1])) {
            $path = '/home/' . rawurlencode($pair[1]) . '?locale=' . rawurlencode($this->lang);
            $params = array();
        } else if ($pair[0] === self::CATEGORY_GENRE && isset($pair[1])) {
            $path = '/catalog';
            $params = array('genre' => $pair[1]);
        } else {
            $path = '/catalog';
            $params = array('kind' => $query_id);
        }

        return $this->get_cards_page($query_id, $path, $params, $cursor);
    }

    /**
     * @inheritDoc
     */
    public function getSearchList($keyword)
    {
        hd_debug_print(null, true);
        hd_debug_print("getSearchList: $keyword");

        $cursor = $this->get_current_page_index($keyword);
        if ($cursor < 0) {
            return array();
        }

        return $this->get_cards_page($keyword, '/catalog', array('q' => $keyword), $cursor);
    }

    /**
     * @inheritDoc
     */
    public function getFilterList($query_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("getFilterList: $query_id");

        $filter_params = $this->get_filter_params($query_id);
        if (empty($filter_params)) {
            return array();
        }

        $cursor = $this->get_current_page_index($query_id);
        if ($cursor < 0) {
            return array();
        }

        $params = array();
        foreach (array('kind' => 'kind', 'genre' => 'genre', 'country' => 'country', 'order' => 'sort') as $key => $name) {
            if (isset($filter_params[$key])) {
                $params[$name] = $filter_params[$key];
            }
        }

        return $this->get_cards_page($query_id, '/catalog', $params, $cursor);
    }

    /**
     * @inheritDoc
     */
    public function TryLoadMovie($movie_id)
    {
        hd_debug_print(null, true);
        hd_debug_print("Try Load Movie: $movie_id");

        $is_movie = strpos($movie_id, self::MOVIE_PREFIX) === 0;
        if (!$is_movie && strpos($movie_id, self::SERIES_PREFIX) !== 0) {
            hd_debug_print("Unknown movie id: $movie_id");
            return null;
        }

        $id = substr($movie_id, 2);
        $lang = rawurlencode($this->lang);
        if ($is_movie) {
            $path = "/movies/$lang/" . rawurlencode($id) . '?variants=all';
        } else {
            $path = "/series/$lang/" . rawurlencode($id);
        }

        $data = $this->api_request($path, Curl_Wrapper::CACHE_RESPONSE);
        if (!is_array($data) || !isset($data['title'])) {
            hd_debug_print("failed to load movie: $movie_id");
            return null;
        }

        $title = safe_get_value($data, 'title');
        $people = safe_get_value($data, 'people', array());
        $directors = array();
        foreach (safe_get_value($data, 'directors', array()) as $person_id) {
            $name = safe_get_value($people, array($person_id, 'name'));
            if (!empty($name)) {
                $directors[] = $name;
            }
        }

        $actors = array();
        foreach (safe_get_value($data, 'actors', array()) as $actor) {
            $name = safe_get_value($people, array(safe_get_value($actor, 'person_id'), 'name'));
            if (!empty($name)) {
                $actors[] = $name;
            }
        }

        // the rating is not of IMDb or Kinopoisk: the source is not told
        $rate_details = array();
        $rating = safe_get_value($data, 'rating');
        if (!empty($rating)) {
            $rate_details[TR::t('vod_rating')] = (string)round((float)$rating, 1);
        }

        $age = safe_get_value($data, 'age_rating');
        if ($age !== null && $age !== '') {
            $rate_details[TR::t('vod_screen_age_limit')] = "$age+";
        }

        $details = array();
        $resolution = safe_get_value($data, 'resolution');
        if (!empty($resolution)) {
            $details[TR::t('vod_screen_quality')] = $resolution;
        }

        $movie = new Movie($movie_id, $this->plugin);
        $movie->set_data(
            $title,                                                         // caption
            safe_get_value($data, 'original_title', ''),                    // caption_original
            safe_get_value($data, 'description', ''),                       // description
            $this->get_poster_url($data),                                   // poster_url
            (int)round((int)safe_get_value($data, 'duration_sec', 0) / 60),  // length_min
            safe_get_value($data, 'year', ''),                              // year
            implode(', ', $directors),                                      // director
            '',                                                             // scenario
            implode(', ', $actors),                                         // actors
            implode(', ', (array)safe_get_value($data, 'genres', array())),  // genres
            '',                                                             // rate_imdb
            '',                                                             // rate_kinopoisk
            '',                                                             // rate_mpaa
            implode(', ', (array)safe_get_value($data, 'countries', array())), // country
            '',                                                             // budget
            $details,                                                       // details
            $rate_details                                                   // rate_details
        );
        $movie->set_trailer_url($this->get_trailer_url($data));

        if ($is_movie) {
            $this->add_movie_variants($movie, $movie_id, $title, safe_get_value($data, 'variants', array()));
        } else {
            $this->add_series_seasons($movie, safe_get_value($data, 'seasons', array()));
        }

        return $movie->has_series() ? $movie : null;
    }

    /**
     * The trailer as the TeamPlay app plays it: the url of the document (api.teamplay.city/factory_cat/trailers/, 404
     * itself) names a public mp4 of the site by its sha256; any other url is no trailer for the app either
     *
     * @param array $data movie or series document
     * @return string empty - no trailer
     */
    protected function get_trailer_url($data)
    {
        if (safe_get_value($data, 'adult')) {
            return '';
        }

        $url = (string)safe_get_value($data, 'trailer_url', '');
        if (!preg_match('#^https://api\.teamplay\.city/factory_cat/trailers/([a-f0-9]{64}\.mp4)$#', $url, $m)) {
            return '';
        }

        return $this->site . self::TRAILERS_PATH . $m[1];
    }

    /**
     * The stream url of the asset is asked right before the playback: it carries a token of its own
     *
     * @inheritDoc
     */
    public function get_vod_stream_url($playback_url, $plugin_cookies)
    {
        hd_debug_print(null, true);
        hd_debug_print("asset: $playback_url", true);

        $response = $this->api_request('/stream/' . rawurlencode($playback_url) . '?slot=' . self::SLOT);
        $url = safe_get_value($response, array('data', 'streamUrl'), '');
        if (empty($url) || strpos($url, 'https://') !== 0) {
            hd_debug_print("No stream url for asset $playback_url: " . json_format_unescaped($response));
            return '';
        }

        $dune_params = $this->plugin->collect_dune_params($this->playlist_id);
        if (!empty($dune_params)) {
            $magic = str_replace(array('=', '+'), array(':', '%20'), http_build_query($dune_params, null, ','));
            $url .= DUNE_PARAMS_MAGIC . $magic;
        }

        return $url;
    }

    ///////////////////////////////////////////////////////////////////////

    /**
     * @return array kind => caption
     */
    protected static function get_kind_captions()
    {
        return array(
            self::CATEGORY_MOVIE => TR::t('vod_screen_all_movies'),
            self::CATEGORY_SERIES => TR::t('vod_screen_all_serials'),
            self::CATEGORY_COLLECTION => TR::t('vod_collections'),
        );
    }

    /**
     * Rows of the home screen: the static document of the release (public, its name is the hash of its content,
     * so it is cached for long), the api if there is no document
     *
     * @param array $options
     * @return array
     */
    protected function get_home_rows($options)
    {
        $doc_url = safe_get_value($options, array('home_urls', self::CATEGORY_FEATURED));
        if (!empty($doc_url)) {
            $doc = $this->get_static_document($doc_url);
            if (isset($doc['rows']) && is_array($doc['rows'])) {
                return $doc['rows'];
            }
        }

        $home = $this->api_request('/home?locale=' . rawurlencode($this->lang), Curl_Wrapper::CACHE_RESPONSE);
        return is_array($home) ? safe_get_value($home, 'rows', array()) : array();
    }

    /**
     * A page of cards of the catalog or a shelf, the next page starts from the cursor of the response
     *
     * @param string $query_id
     * @param string $path
     * @param array $params
     * @param int $cursor
     * @return Short_Movie[]
     */
    protected function get_cards_page($query_id, $path, $params, $cursor)
    {
        if ($path === '/catalog') {
            $params = array_merge(array('lang' => $this->lang, 'view' => 'all', 'sort' => 'newest'), $params);
        }

        $params['cursor'] = $cursor;
        $params['limit'] = self::PAGE_LIMIT;
        $path .= (strpos($path, '?') === false ? '?' : '&') . http_build_query($params);

        $response = $this->api_request($path, Curl_Wrapper::CACHE_RESPONSE);
        $movies = array();
        foreach (safe_get_value($response, 'cards', array()) as $card) {
            $movie = $this->make_short_movie($card);
            if (!is_null($movie)) {
                $movies[] = $movie;
            }
        }

        $next = safe_get_value($response, 'next_cursor');
        if (!empty($movies) && is_numeric($next) && (int)$next > $cursor) {
            $this->shift_next_page_index($query_id, (int)$next - $cursor);
        } else {
            $this->stop_page_index($query_id);
        }

        hd_debug_print('Movies found: ' . count($movies));
        return $movies;
    }

    /**
     * @param array $card
     * @return Short_Movie|null
     */
    protected function make_short_movie($card)
    {
        $title = safe_get_value($card, 'title');
        if (empty($title) || safe_get_value($card, 'adult')) {
            return null;
        }

        if (safe_get_value($card, 'kind') === self::CATEGORY_MOVIE && !empty($card['movie_id'])) {
            $id = self::MOVIE_PREFIX . $card['movie_id'];
        } else if (!empty($card['series_key'])) {
            $id = self::SERIES_PREFIX . $card['series_key'];
        } else {
            return null;
        }

        $movie = new Short_Movie($id, $title, $this->get_poster_url($card),
            Short_Movie::make_info($title,
                safe_get_value($card, 'year', ''),
                implode(', ', (array)safe_get_value($card, 'countries', array())),
                implode(', ', (array)safe_get_value($card, 'genres', array())),
                safe_get_value($card, 'rating', '')));
        $this->set_cached_short_movie($movie);

        return $movie;
    }

    /**
     * The small poster: the big one is 2160x3240. The server has webp only, older firmware gets a jpeg copy
     *
     * @param array $data
     * @return string
     */
    protected function get_poster_url($data)
    {
        foreach (array('poster_thumb_url', 'poster_url') as $key) {
            $url = safe_get_value($data, $key);
            if (!empty($url)) {
                return get_webp_proxy_url($this->make_absolute_url($url));
            }
        }

        return '';
    }

    /**
     * @param string $url
     * @return string
     */
    protected function make_absolute_url($url)
    {
        return strpos($url, '/') === 0 ? $this->site . $url : $url;
    }

    /**
     * The variants of a movie are its qualities
     *
     * @param Movie $movie
     * @param string $movie_id
     * @param string $title
     * @param array $variants
     * @return void
     */
    protected function add_movie_variants($movie, $movie_id, $title, $variants)
    {
        $series = null;
        foreach ($variants as $variant) {
            $asset_id = safe_get_value($variant, 'asset_id');
            if (empty($asset_id)) continue;

            $playback_url = new Movie_Playback_Url($asset_id, false);
            if (is_null($series)) {
                $series = new Movie_Series($movie_id, $title, $playback_url);
            }

            if (count($variants) > 1) {
                $name = self::make_variant_name($variant);
                $series->add_variant_data($asset_id, new Movie_Variant($name, $playback_url));
            }
        }

        if (!is_null($series)) {
            $movie->add_series_data($series);
        }
    }

    /**
     * @param array $variant
     * @return string
     */
    protected static function make_variant_name($variant)
    {
        $parts = array();
        foreach (array('resolution', 'codec') as $key) {
            $value = safe_get_value($variant, $key);
            if (!empty($value)) {
                $parts[] = $value;
            }
        }

        $languages = safe_get_value($variant, 'audio_languages', array());
        if (!empty($languages) && is_array($languages)) {
            $parts[] = implode('/', $languages);
        }

        return empty($parts) ? (string)safe_get_value($variant, 'asset_id') : implode(' ', $parts);
    }

    /**
     * @param Movie $movie
     * @param array $seasons
     * @return void
     */
    protected function add_series_seasons($movie, $seasons)
    {
        foreach ($seasons as $season) {
            $season_id = (string)safe_get_value($season, 'season', '1');
            $episodes = safe_get_value($season, 'episodes', array());
            if (empty($episodes)) continue;

            $movie->add_season_data(new Movie_Season($season_id));
            foreach ($episodes as $episode) {
                $asset_id = safe_get_value($episode, 'asset_id');
                if (empty($asset_id)) continue;

                $number = safe_get_value($episode, 'episode', '');
                $series = new Movie_Series($asset_id, TR::t('vod_screen_series__1', $number),
                    new Movie_Playback_Url($asset_id, false), $season_id);
                $series->description = (string)safe_get_value($episode, 'title', '');
                foreach (array('episode_poster_thumb_url', 'poster_thumb_url') as $key) {
                    $poster = safe_get_value($episode, $key);
                    if (!empty($poster)) {
                        $series->poster = get_webp_proxy_url($this->make_absolute_url($poster));
                        break;
                    }
                }

                $movie->add_series_data($series);
            }
        }
    }

    /**
     * A static document of the release: public, the name is the sha256 of the content, so a cached copy never
     * gets old. A document that does not match its name is not used.
     *
     * @param string $url
     * @return array|null
     */
    protected function get_static_document($url)
    {
        /** @var array $m */
        if (!preg_match('#/metadata/([0-9a-f]{64})\.json$#', $url, $m)) {
            return null;
        }

        $curl_wrapper = Curl_Wrapper::getInstance($this->playlist_id);
        $curl_wrapper->set_file_cache_time(24 * 30);
        $body = $curl_wrapper->download_content($this->make_absolute_url($url), Curl_Wrapper::RET_RAW, Curl_Wrapper::CACHE_RESPONSE);
        if ($body === false || hash('sha256', $body) !== $m[1]) {
            hd_debug_print("Bad static document: $url");
            Curl_Wrapper::drop_last_cached_response();
            return null;
        }

        $doc = json_decode($body, true);
        return is_array($doc) ? $doc : null;
    }

    /**
     * A request of the personal api. An access token that is not accepted is renewed once.
     * Without tokens the library needs the one-time code (auth_required).
     *
     * @param string $path
     * @param int $cache_opt
     * @return array|false
     */
    protected function api_request($path, $cache_opt = 0)
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $this->get_access_token();
            if (empty($token)) {
                Dune_Last_Error::set_last_error(LAST_ERROR_VOD_LIST,
                    $this->auth_required ? TR::load('vod_auth_required') : self::make_error_text());
                return false;
            }

            $curl_opt = array(
                API_COMMAND_ADD_PARAMS => $path,
                CURLOPT_HTTPHEADER => array("Authorization: Bearer $token", 'Accept: application/json'),
            );
            $response = $this->provider->execApiCommandResponse(API_COMMAND_GET_VOD, $curl_opt, Curl_Wrapper::RET_ARRAY, $cache_opt);
            if (is_array($response)) {
                return $response;
            }

            if (Curl_Wrapper::get_http_code() !== 401) {
                hd_debug_print("VOD request failed: $path");
                Dune_Last_Error::set_last_error(LAST_ERROR_VOD_LIST, self::make_error_text());
                return false;
            }

            // the access token is not accepted: it is renewed by the refresh token
            hd_debug_print('access token is not accepted');
            $this->provider->RemoveProviderCookie(self::COOKIE_ACCESS_TOKEN);
        }

        Dune_Last_Error::set_last_error(LAST_ERROR_VOD_LIST, TR::load('vod_auth_required'));
        $this->auth_required = true;
        return false;
    }

    /**
     * @return string the access token, renewed if it is expired; empty if there is none
     */
    protected function get_access_token()
    {
        $token = $this->provider->GetProviderCookie(self::COOKIE_ACCESS_TOKEN, true);
        if (!empty($token)) {
            return $token;
        }

        return $this->refresh_tokens() ? $this->provider->GetProviderCookie(self::COOKIE_ACCESS_TOKEN, true) : '';
    }

    /**
     * The tokens are renewed by the refresh token. Without a refresh token, or if the server rejects it,
     * the library needs the one-time code.
     *
     * @return bool
     */
    protected function refresh_tokens()
    {
        $refresh_token = $this->provider->GetProviderCookie(self::COOKIE_REFRESH_TOKEN, true);
        if (empty($refresh_token)) {
            hd_debug_print('no refresh token, the one-time code is needed');
            $this->auth_required = true;
            return false;
        }

        $response = $this->auth_request(self::AUTH_REFRESH, array('refreshToken' => $refresh_token));
        if ($response === false) {
            $http_code = Curl_Wrapper::get_http_code();
            hd_debug_print("token refresh failed: $http_code " . self::get_response_error_code());
            if ($http_code === 401 || $http_code === 403) {
                $this->provider->RemoveProviderCookie(self::COOKIE_ACCESS_TOKEN);
                $this->provider->RemoveProviderCookie(self::COOKIE_REFRESH_TOKEN);
                $this->auth_required = true;
            }
            return false;
        }

        return $this->save_tokens(safe_get_value($response, 'data', array()));
    }

    /**
     * @param array $data data of the exchange or refresh response
     * @return bool
     */
    protected function save_tokens($data)
    {
        $access_token = safe_get_value($data, 'accessToken');
        if (empty($access_token)) {
            return false;
        }

        $now = time();
        // renewed a minute earlier: the token must not expire on the way
        $access_ttl = (int)safe_get_value($data, 'accessExpiresIn', 3600);
        $this->provider->SetProviderCookie(self::COOKIE_ACCESS_TOKEN, $access_token, $now + max(60, $access_ttl - 60));

        // the refresh response may keep the refresh token: the stored one stays with its expiration
        $refresh_token = safe_get_value($data, 'refreshToken');
        if (!empty($refresh_token)) {
            $refresh_ttl = (int)safe_get_value($data, 'refreshExpiresIn', self::REFRESH_TTL);
            $this->provider->SetProviderCookie(self::COOKIE_REFRESH_TOKEN, $refresh_token, $now + $refresh_ttl);
        }

        $this->auth_required = false;
        return true;
    }

    /**
     * POST of the auth api, the body is json
     *
     * @param string $path
     * @param array $body
     * @return array|false
     */
    protected function auth_request($path, $body)
    {
        $curl_wrapper = $this->plugin->setup_curl($this->playlist_id);
        $curl_wrapper->set_send_headers(array(CONTENT_TYPE_JSON, 'Accept: application/json'));
        $curl_wrapper->set_post_data($body);
        $response = $curl_wrapper->download_content($this->site . $path, Curl_Wrapper::RET_ARRAY);
        return is_array($response) ? $response : false;
    }

    /**
     * Error code of the last failed api response: {"error":"code"} or {"error":{"code":"code"}}
     *
     * @return string
     */
    protected static function get_response_error_code()
    {
        $json = json_decode(Curl_Wrapper::get_error_response(), true);
        $error = safe_get_value($json, 'error', '');
        if (is_array($error)) {
            $error = safe_get_value($error, 'code', safe_get_value($error, 'message', ''));
        }

        return is_string($error) ? $error : '';
    }

    /**
     * @return string
     */
    protected static function make_error_text()
    {
        $code = Curl_Wrapper::get_http_code();
        $error = self::get_response_error_code();
        if ($code === 0) {
            return TR::load('err_load_vod') . "\n" . Curl_Wrapper::get_error_summary();
        }

        return TR::load('err_load_vod') . "\nHTTP $code" . (empty($error) ? '' : ": $error");
    }
}
