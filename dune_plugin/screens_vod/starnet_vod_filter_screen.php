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

require_once 'screens_vod/starnet_vod_search_screen.php';

/**
 * Filters of the media library as the dialog of the search history (see Starnet_Vod_Search_Screen): 'New filter' and
 * the saved filters are buttons, OK on a filter shows its movies. The popup menu and the keys edit, move and delete
 * a filter. A new or an edited filter is made in the filter dialog of the provider (Vod_Standard::AddFilterUI()).
 * The screen has no folder of its own, it is only the handler of the dialogs.
 */
class Starnet_Vod_Filter_Screen extends Starnet_Vod_Search_Screen
{
    const ID = 'filter_screen';

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        if ($user_input->control_id !== ACTION_RUN_FILTER) {
            return parent::handle_user_input($user_input, $plugin_cookies);
        }

        hd_debug_print(null, true);

        $filter_string = $this->plugin->vod->CompileSaveFilterItem($user_input);
        if (empty($filter_string)) {
            return null;
        }

        hd_debug_print("filter string: $filter_string", true);
        // the id of the edited filter, -1 adds a new one
        $this->plugin->set_settings_value(VOD_FILTER_LIST, $filter_string, (int)safe_get_value($user_input, ACTION_ITEMS_EDIT, -1));

        // the button of the filter dialog closes it, the history dialog below it is closed here
        $action = $this->make_run_search_action($user_input, $filter_string);
        if (safe_get_value($user_input, self::PARAM_OVER_HISTORY)) {
            $action = Action_Factory::close_dialog_and_run($action);
        }
        return $action;
    }

    /**
     * @inheritDoc
     */
    protected function get_dialog_title()
    {
        return TR::t(VOD_FILTER_GROUP_CAPTION);
    }

    /**
     * @inheritDoc
     */
    protected function get_new_button_caption()
    {
        return TR::t('new_filter');
    }

    /**
     * @inheritDoc
     */
    protected function get_new_button_icon()
    {
        return get_image_path('filter.png');
    }

    /**
     * The saved filter is 'name:value' pairs with the raw keys of the values ('genre:21'): it is shown by the titles
     * and the values of the filter dialog of the provider ('Genre: science fiction'). A pair the provider does not
     * know is shown as it is
     *
     * @inheritDoc
     */
    protected function get_query_caption($query)
    {
        $parts = array();
        foreach (explode(',', $query) as $pair) {
            $pos = strpos($pair, ':');
            $type = $pos === false ? null : $this->plugin->vod->get_filter_type(substr($pair, 0, $pos));
            if (!is_array($type) || !isset($type['title'])) {
                $parts[] = $pair;
                continue;
            }

            $value = substr($pair, $pos + 1);
            if (!empty($type['values']) && isset($type['values'][$value]) && is_string($type['values'][$value])) {
                $value = TR::translate($type['values'][$value]);
            }
            $parts[] = TR::translate((string)$type['title']) . ": $value";
        }

        return implode(', ', $parts);
    }

    /**
     * Filter dialog of the provider for a new or an edited filter
     *
     * @inheritDoc
     */
    protected function make_input_dialog($context, $edited, $over_history)
    {
        $id = $edited === '' ? false : $this->plugin->get_settings_value_id(VOD_FILTER_LIST, $edited);

        $params = $context;
        $params[self::PARAM_OVER_HISTORY] = $over_history ? 1 : 0;

        return $this->plugin->vod->AddFilterUI($this, empty($id) ? -1 : (int)$id, $params);
    }

    /**
     * @inheritDoc
     */
    protected function get_history_list()
    {
        return VOD_FILTER_LIST;
    }

    /**
     * Movies of the filter
     *
     * @inheritDoc
     */
    protected function make_run_search_action($user_input, $query)
    {
        return Action_Factory::open_folder(
            Starnet_Vod_Movie_List_Screen::make_vod_media_url_str(Vod_Category::FLAG_FILTER, $query), TR::t('filter'));
    }
}
