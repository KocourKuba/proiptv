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


require_once 'lib/vod/vod_category.php';
require_once 'starnet_vod_search_screen.php';

/**
 * Search history of 'Search in media libraries': the same dialog as the search history of one media library
 * ('New search' and the queries, edit, order, delete), but the queries are kept apart from the history of every
 * media library, in the plugin parameter PARAM_VOD_MERGED_SEARCH_LIST (json list), and the query is searched in
 * the media libraries selected in the show settings (Starnet_Vod_Libraries_Screen::make_search_action())
 */
class Starnet_Vod_Merged_Search_History_Screen extends Starnet_Vod_Search_Screen
{
    const ID = 'vod_merged_search_history';

    /**
     * Action that shows the search history dialog of the media libraries
     *
     * @param bool $from_tv the search is started from the catalog of the TV section: the found movies keep the rows view
     * @return array|null
     */
    public static function make_show_libraries_history_action($from_tv = false)
    {
        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW_HISTORY, null,
            array(PARAM_FROM_TV => $from_tv ? 1 : 0));
    }

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        hd_debug_print(null, true);

        // the history is a plugin parameter: a fresh php process needs the plugin db
        $this->plugin->init_plugin();

        return parent::handle_user_input($user_input, $plugin_cookies);
    }

    /**
     * @inheritDoc
     */
    protected function get_context_params($user_input)
    {
        return array(PARAM_FROM_TV => (int)safe_get_value($user_input, PARAM_FROM_TV, 0));
    }

    /**
     * @inheritDoc
     */
    protected function get_dialog_title()
    {
        return TR::t('vod_search_libraries');
    }

    /**
     * @inheritDoc
     */
    protected function get_history_queries()
    {
        $queries = json_decode((string)$this->plugin->get_parameter(PARAM_VOD_MERGED_SEARCH_LIST, ''), true);
        if (!is_array($queries)) {
            return array();
        }

        $result = array();
        foreach ($queries as $query) {
            if (is_string($query) && $query !== '') {
                $result[] = $query;
            }
        }

        return $result;
    }

    /**
     * @param string[] $queries
     * @return void
     */
    protected function set_history_queries($queries)
    {
        $this->plugin->set_parameter(PARAM_VOD_MERGED_SEARCH_LIST, json_encode(array_values($queries)));
    }

    /**
     * @inheritDoc
     */
    protected function save_history_query($query, $edited)
    {
        $queries = $this->get_history_queries();
        $pos = $edited === '' ? false : array_search($edited, $queries, true);
        if ($pos === false) {
            // a new query is added to the end, a query already in the history keeps its place
            if (!in_array($query, $queries, true)) {
                $queries[] = $query;
            }
        } else {
            $queries[$pos] = $query;
            // the edited query became one that is already in the history: it is listed once, in its old place
            $queries = array_values(array_unique($queries));
        }

        $this->set_history_queries($queries);
    }

    /**
     * @inheritDoc
     */
    protected function remove_history_query($query)
    {
        $queries = $this->get_history_queries();
        $pos = array_search($query, $queries, true);
        if ($pos !== false) {
            unset($queries[$pos]);
            $this->set_history_queries($queries);
        }
    }

    /**
     * @inheritDoc
     */
    protected function move_history_query($query, $direction)
    {
        $queries = $this->get_history_queries();
        $pos = array_search($query, $queries, true);
        if ($pos === false) {
            return;
        }

        $new_pos = $direction === Ordered_Array::UP ? $pos - 1 : $pos + 1;
        if ($new_pos < 0 || $new_pos >= count($queries)) {
            return;
        }

        $queries[$pos] = $queries[$new_pos];
        $queries[$new_pos] = $query;
        $this->set_history_queries($queries);
    }

    /**
     * @inheritDoc
     */
    protected function make_run_search_action($user_input, $query)
    {
        $playlist_ids = Starnet_Vod_Libraries_Screen::get_search_playlist_ids($this->plugin);
        if (empty($playlist_ids)) {
            return Action_Factory::show_title_dialog(TR::t('search'), TR::t('err_no_vod_libraries'));
        }

        $from_tv = (bool)safe_get_value($user_input, PARAM_FROM_TV, 0);

        // 'Nothing found' and the search errors bring the search history back: it was closed to run the search
        return Starnet_Vod_Libraries_Screen::make_search_action($this->plugin, $query, $playlist_ids, $from_tv,
            self::make_show_libraries_history_action($from_tv));
    }
}
