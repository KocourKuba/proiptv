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

require_once 'lib/user_input_handler.php';
require_once 'lib/user_input_handler_registry.php';

/**
 * Dialog with the list of the EPG sources (XMLTV or the Internet EPG servers) of the active playlist, it replaces the
 * screens of the sources. ENTER selects or unselects a source, the selected sources are listed first in their
 * priority order, LEFT/RIGHT move a selected source up/down, blue edits it, POPUP has all actions of the source.
 * Sources are added from the popup menu, an empty list has the only button that adds one. The list is shown by pages
 * (P+/P-) so it does not scroll and the hints of the keys below it are always seen; UP/DOWN past the first or the last
 * row of a page turn it too. Closing the dialog reloads the playlist of the screen it was opened from if the EPG
 * sources were changed.
 */
abstract class Abstract_Sources_Dialog implements User_Input_Handler
{
    const ID = 'abstract_sources_dialog';

    // opens the dialog: make_show_action()
    const ACTION_SHOW = 'show_sources_dialog';
    // popup menu item of ENTER: select or unselect the source
    const ACTION_TOGGLE = 'toggle_source';
    // the dialog is closed for a file chooser or a folder screen and shown again after it
    const ACTION_REOPEN = 'reopen_sources_dialog';

    // the only button of an empty list: add a source; prefix and the page it is shown on
    const CONTROL_ADD = 'sources_add_';
    // a button of a source: prefix and the index of the source in the list
    const CONTROL_ROW = 'sources_row_';
    // id of the source an item of the popup menu is about
    const PARAM_SOURCE_ID = 'source_id';

    // the list looks like the search history dialog of the media library (Starnet_Vod_Search_Screen)
    const DLG_BUTTON_WIDTH = 1200;
    const DLG_BUTTON_HEIGHT = 44;
    const DLG_ROW_STEP = 69;
    const DLG_MAX_HEIGHT = 1137;
    const ROWS_PER_PAGE = 10;
    const TIMER_MS = 1000;

    const KEY_GREEN_ICON = 'gui_skin://special_icons/controls_button_green.aai';
    const KEY_YELLOW_ICON = 'gui_skin://special_icons/controls_button_yellow.aai';
    const KEY_BLUE_ICON = 'gui_skin://special_icons/controls_button_blue.aai';
    const KEY_P_MINUS_ICON = 'gui_skin://special_icons/controls_button_p_minus.aai';
    const KEY_P_PLUS_ICON = 'gui_skin://special_icons/controls_button_p_plus.aai';

    /**
     * @var Default_Dune_Plugin
     */
    protected $plugin;

    /**
     * @var string|null id of the screen the dialog was opened from, its ACTION_RELOAD is run when the dialog is closed
     */
    protected $source_window;

    /**
     * @var bool the EPG sources were changed: the playlist is reloaded when the dialog is closed
     */
    protected $changed = false;

    /**
     * @param Default_Dune_Plugin $plugin
     */
    public function __construct(Default_Dune_Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * @inheritDoc
     */
    public function get_handler_id()
    {
        return static::ID . '_handler';
    }

    /**
     * Action that opens the dialog
     *
     * @param string $source_window_id id of the screen that handles ACTION_RELOAD after a change of the sources
     * @return array|null
     */
    public static function make_show_action($source_window_id)
    {
        return User_Input_Handler_Registry::create_screen_action(static::ID, self::ACTION_SHOW, null,
            array(PARAM_SOURCE_WINDOW_ID => $source_window_id));
    }

    ///////////////////////////////////////////////////////////////////////
    // The sources

    /**
     * @return string
     */
    abstract protected function get_title();

    /**
     * Ids of all sources in the order of their table
     *
     * @return array
     */
    abstract protected function get_all_ids();

    /**
     * Ids of the selected sources in their priority order, also the ones that are gone
     *
     * @return array
     */
    abstract protected function get_selected_ids();

    /**
     * @param string[] $ids the selected sources in their priority order
     * @return void
     */
    abstract protected function set_selected_ids($ids);

    /**
     * Text and icon of the button of a source
     *
     * @param string $id
     * @param object $plugin_cookies
     * @return array (text: escaped smart label markup, icon path)
     */
    abstract protected function get_row_caption($id, $plugin_cookies);

    /**
     * @return string caption of the add button of an empty list
     */
    abstract protected function get_add_caption();

    /**
     * Action of the add button of an empty list
     *
     * @return array|null
     */
    abstract protected function do_add();

    /**
     * ENTER on a source: select or unselect it
     *
     * @param string $id
     * @param object $plugin_cookies
     * @return array|null null - the dialog is shown again
     */
    abstract protected function toggle_source($id, $plugin_cookies);

    /**
     * Items of the popup menu before the items of the color keys
     *
     * @param array $menu_items
     * @param string|null $id the focused source, null on the add button of an empty list
     * @return void
     */
    abstract protected function add_menu_items(&$menu_items, $id);

    /**
     * Blue key: edit the source
     *
     * @param string $id
     * @return array|null
     */
    abstract protected function do_edit($id);

    /**
     * Own keys of the dialog of a kind of the sources
     *
     * @return array
     */
    protected function get_extra_key_actions()
    {
        return array();
    }

    /**
     * Whether the dialog has to be refreshed by the timer (a source is downloaded or indexed)
     *
     * @param object $plugin_cookies
     * @return bool
     */
    protected function is_timer_needed($plugin_cookies)
    {
        return false;
    }

    /**
     * GUI_EVENT_TIMER: the dialog is shown again keeping the focus
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array|null
     */
    protected function on_timer($user_input, $plugin_cookies)
    {
        return $this->reset_dialog_keep_focus($user_input, $plugin_cookies);
    }

    /**
     * A new php process (the plugin server was restarted while its screen stayed on the screen) has neither the
     * settings nor the playlist: the sources come from both, so they are loaded before any action of the dialog
     *
     * @param object $plugin_cookies
     * @return void
     */
    protected function ensure_plugin_loaded(&$plugin_cookies)
    {
        if (!$this->plugin->is_plugin_inited()) {
            $this->plugin->init_plugin();
        }
        if (!$this->plugin->is_channels_loaded() && !$this->plugin->is_channels_load_failed()) {
            $this->plugin->load_channels($plugin_cookies);
        }
    }

    ///////////////////////////////////////////////////////////////////////
    // User_Input_Handler interface

    /**
     * @inheritDoc
     */
    public function handle_user_input(&$user_input, &$plugin_cookies)
    {
        $this->ensure_plugin_loaded($plugin_cookies);
        $control_id = $user_input->control_id;

        if (strpos($control_id, self::CONTROL_ADD) === 0) {
            return $this->do_add();
        }

        if ($control_id === self::ACTION_TOGGLE || strpos($control_id, self::CONTROL_ROW) === 0) {
            $id = $this->get_source_id($user_input);
            if ($id === null) {
                return null;
            }

            $action = $this->toggle_source($id, $plugin_cookies);
            return $action !== null ? $action : $this->reset_dialog($id, $plugin_cookies);
        }

        switch ($control_id) {
            case self::ACTION_SHOW:
                $this->source_window = safe_get_value($user_input, PARAM_SOURCE_WINDOW_ID);
                $this->changed = false;
                return $this->make_dialog(null, $plugin_cookies);

            case self::ACTION_REOPEN:
                return $this->make_dialog(safe_get_value($user_input, self::PARAM_SOURCE_ID), $plugin_cookies);

            case GUI_EVENT_KEY_RETURN:
            case GUI_EVENT_KEY_TOP_MENU:
                return $this->make_close_action();

            case GUI_EVENT_TIMER:
                return $this->on_timer($user_input, $plugin_cookies);

            case GUI_EVENT_KEY_POPUP_MENU:
                return $this->make_popup_menu($this->get_source_id($user_input));

            case ACTION_ITEM_UP:
            case ACTION_ITEM_DOWN:
                $id = $this->get_source_id($user_input);
                $selected = $this->get_existing_selected_ids();
                if ($id === null) {
                    return null;
                }
                $pos = array_search($id, $selected, true);
                if ($pos === false) {
                    // the order of the selected sources is their priority, the others are not ordered
                    return Action_Factory::show_title_dialog(TR::t('warning'), TR::t('sources_move_selected_only'));
                }

                $new_pos = $pos + ($control_id === ACTION_ITEM_UP ? -1 : 1);
                if ($new_pos < 0 || $new_pos >= count($selected)) {
                    return null;
                }

                $selected[$pos] = $selected[$new_pos];
                $selected[$new_pos] = $id;
                $this->set_selected_ids($selected);
                $this->changed = true;
                return $this->reset_dialog($id, $plugin_cookies);

            case ACTION_ITEMS_EDIT:
                $id = $this->get_source_id($user_input);
                return $id === null ? null : $this->do_edit($id);

            case GUI_EVENT_KEY_UP:
            case GUI_EVENT_KEY_DOWN:
                // the keys in the actions map of a dialog replace its own navigation: the plugin moves the focus.
                // UP from the first source of a page and DOWN from the last one turn the page
                $rows = $this->get_rows();
                $id = $this->get_source_id($user_input);
                $idx = $id === null ? false : array_search($id, $rows, true);
                if ($idx === false) {
                    return null;
                }

                $new_idx = $idx + ($control_id === GUI_EVENT_KEY_UP ? -1 : 1);
                return isset($rows[$new_idx]) ? $this->reset_dialog($rows[$new_idx], $plugin_cookies) : null;

            case GUI_EVENT_KEY_P_PLUS:
            case GUI_EVENT_KEY_P_MINUS:
                $rows = $this->get_rows();
                $id = $this->get_source_id($user_input);
                $idx = $id === null ? false : array_search($id, $rows, true);
                if ($idx === false) {
                    return null;
                }

                // the dialog gets the P keys swapped: GUI_EVENT_KEY_P_PLUS comes from the P- key of the remote
                $new_page = (int)floor($idx / self::ROWS_PER_PAGE) + ($control_id === GUI_EVENT_KEY_P_PLUS ? -1 : 1);
                if ($new_page < 0 || $new_page >= self::get_pages_count(count($rows))) {
                    // no page before the first one or after the last one: the focus goes to the first or the last source
                    $edge_idx = $new_page < 0 ? 0 : count($rows) - 1;
                    return $idx === $edge_idx ? null : $this->reset_dialog($rows[$edge_idx], $plugin_cookies);
                }

                // the focus keeps its row on the other page, the last source when the last page is shorter
                $new_idx = min($new_page * self::ROWS_PER_PAGE + $idx % self::ROWS_PER_PAGE, count($rows) - 1);
                return $this->reset_dialog($rows[$new_idx], $plugin_cookies);
        }

        return null;
    }

    ///////////////////////////////////////////////////////////////////////
    // The dialog

    /**
     * @param string|null $focus_id the source to focus, null - the first one
     * @param object $plugin_cookies
     * @return array
     */
    protected function make_dialog($focus_id, $plugin_cookies)
    {
        list($page, $sel_ndx) = $this->get_focus($focus_id);
        $attrs = array(
            'initial_sel_ndx' => $sel_ndx,
            'actions' => $this->get_key_actions(),
            'max_height' => self::DLG_MAX_HEIGHT,
        );

        if ($this->is_timer_needed($plugin_cookies)) {
            $attrs['timer'] = Action_Factory::timer(self::TIMER_MS);
        }

        return Action_Factory::show_dialog($this->get_defs($page, $plugin_cookies), $this->get_title(), 0, false, $attrs);
    }

    /**
     * The open dialog is shown again with the focus on the source
     *
     * @param string|null $focus_id null - the first button of the page $add_page
     * @param object $plugin_cookies
     * @param int $add_page page whose first button gets the focus when $focus_id is not found
     * @return array
     */
    protected function reset_dialog($focus_id, $plugin_cookies, $add_page = 0)
    {
        list($page, $sel_ndx) = $this->get_focus($focus_id, $add_page);
        $post_action = null;
        if ($this->is_timer_needed($plugin_cookies)) {
            $post_action = Action_Factory::change_behaviour($this->get_key_actions(), self::TIMER_MS);
        }

        return Action_Factory::reset_controls($this->get_defs($page, $plugin_cookies), $post_action, $sel_ndx);
    }

    /**
     * The open dialog is shown again with the focus where it is: on the focused source or the first button of its page
     *
     * @param object $user_input
     * @param object $plugin_cookies
     * @return array
     */
    protected function reset_dialog_keep_focus($user_input, $plugin_cookies)
    {
        return $this->reset_dialog($this->get_source_id($user_input), $plugin_cookies, $this->get_selected_page($user_input));
    }

    /**
     * The dialog is closed by an action (a file chooser, a folder screen): it is shown again by ACTION_REOPEN
     *
     * @param string|null $focus_id
     * @return array
     */
    protected function make_reopen_action($focus_id = null)
    {
        return User_Input_Handler_Registry::create_action($this, self::ACTION_REOPEN, null,
            array(self::PARAM_SOURCE_ID => $focus_id));
    }

    /**
     * RETURN: the dialog is closed, the playlist is reloaded if the sources were changed
     *
     * @return array
     */
    protected function make_close_action()
    {
        $changed = $this->changed;
        $this->changed = false;
        if ($changed && !empty($this->source_window)) {
            hd_debug_print("Sources changed, reload: $this->source_window", true);
            $reload = User_Input_Handler_Registry::create_screen_action($this->source_window, ACTION_RELOAD);
            if ($reload !== null) {
                return Action_Factory::close_dialog_and_run($reload);
            }
        }

        return Action_Factory::close_dialog();
    }

    /**
     * @return array
     */
    protected function get_key_actions()
    {
        $actions = array(
            GUI_EVENT_KEY_RETURN => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_RETURN),
            GUI_EVENT_KEY_TOP_MENU => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_TOP_MENU),
            GUI_EVENT_KEY_POPUP_MENU => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_POPUP_MENU),
            GUI_EVENT_KEY_LEFT => User_Input_Handler_Registry::create_action($this, ACTION_ITEM_UP),
            GUI_EVENT_KEY_RIGHT => User_Input_Handler_Registry::create_action($this, ACTION_ITEM_DOWN),
            GUI_EVENT_KEY_UP => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_UP),
            GUI_EVENT_KEY_DOWN => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_DOWN),
            GUI_EVENT_KEY_D_BLUE => User_Input_Handler_Registry::create_action($this, ACTION_ITEMS_EDIT),
            GUI_EVENT_KEY_P_PLUS => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_P_PLUS),
            GUI_EVENT_KEY_P_MINUS => User_Input_Handler_Registry::create_action($this, GUI_EVENT_KEY_P_MINUS),
            GUI_EVENT_TIMER => User_Input_Handler_Registry::create_action($this, GUI_EVENT_TIMER),
        );

        foreach ($this->get_extra_key_actions() as $key => $action) {
            $actions[$key] = $action;
        }

        return $actions;
    }

    /**
     * Popup menu of the focused source: the own actions, then the actions of the color keys in the key order with the
     * key icons; LEFT and RIGHT that move a source have no items
     *
     * @param string|null $id
     * @return array|null
     */
    protected function make_popup_menu($id)
    {
        $menu_items = array();
        if ($id !== null) {
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this, self::ACTION_TOGGLE,
                TR::t('select_enter'), 'check.png', array(self::PARAM_SOURCE_ID => $id));
        }
        $this->add_menu_items($menu_items, $id);

        if ($id !== null) {
            $params = array(self::PARAM_SOURCE_ID => $id);
            if (!empty($menu_items)) {
                $menu_items[] = Control_Factory::menu_separator();
            }
            $menu_items[] = User_Input_Handler_Registry::create_popup_item($this,
                ACTION_ITEMS_EDIT, TR::t('edit'), self::KEY_BLUE_ICON, $params);
        }

        return empty($menu_items) ? null : Action_Factory::show_popup_menu($menu_items);
    }

    /**
     * Source the action is about: from the popup menu item or the focused button of the dialog
     *
     * @param object $user_input
     * @return string|null null when the add button of an empty list or nothing is focused
     */
    protected function get_source_id($user_input)
    {
        if (isset($user_input->{self::PARAM_SOURCE_ID}) && $user_input->{self::PARAM_SOURCE_ID} !== '') {
            return (string)$user_input->{self::PARAM_SOURCE_ID};
        }

        // a push of a source button names the button itself, a key or a menu item names the focused one
        $control_id = (string)$user_input->control_id;
        if (strpos($control_id, self::CONTROL_ROW) !== 0) {
            $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
            if (strpos($control_id, self::CONTROL_ROW) !== 0) {
                return null;
            }
        }

        $rows = $this->get_rows();
        $idx = (int)substr($control_id, strlen(self::CONTROL_ROW));
        return isset($rows[$idx]) ? $rows[$idx] : null;
    }

    /**
     * Page of the dialog by its focused button
     *
     * @param object $user_input
     * @return int
     */
    protected function get_selected_page($user_input)
    {
        $control_id = (string)safe_get_value($user_input, 'selected_control_id', '');
        if (strpos($control_id, self::CONTROL_ADD) === 0) {
            return (int)substr($control_id, strlen(self::CONTROL_ADD));
        }

        $id = $this->get_source_id($user_input);
        $idx = $id === null ? false : array_search($id, $this->get_rows(), true);
        return $idx === false ? 0 : (int)floor($idx / self::ROWS_PER_PAGE);
    }

    /**
     * Ids of the selected sources that exist, in their priority order, as strings (keys of numeric-looking hashes
     * come back as int)
     *
     * @return string[]
     */
    protected function get_existing_selected_ids()
    {
        $all = array_map('strval', $this->get_all_ids());
        $selected = array();
        foreach ($this->get_selected_ids() as $id) {
            $id = (string)$id;
            if (in_array($id, $all, true) && !in_array($id, $selected, true)) {
                $selected[] = $id;
            }
        }
        return $selected;
    }

    /**
     * Sources in the order of the dialog: the selected ones first in their priority order, the others after them
     *
     * @return string[]
     */
    protected function get_rows()
    {
        $rows = $this->get_existing_selected_ids();
        foreach ($this->get_all_ids() as $id) {
            $id = (string)$id;
            if (!in_array($id, $rows, true)) {
                $rows[] = $id;
            }
        }
        return $rows;
    }

    /**
     * @param string|null $focus_id
     * @param int $add_page page whose first button gets the focus when the source is not found
     * @return array (page, index of the focused button of the page)
     */
    protected function get_focus($focus_id, $add_page = 0)
    {
        $idx = $focus_id === null ? false : array_search((string)$focus_id, $this->get_rows(), true);
        if ($idx === false) {
            return array(max(0, min($add_page, self::get_pages_count(count($this->get_rows())) - 1)), 0);
        }

        $page = (int)floor($idx / self::ROWS_PER_PAGE);
        return array($page, $idx - $page * self::ROWS_PER_PAGE);
    }

    /**
     * @param int $count
     * @return int
     */
    protected static function get_pages_count($count)
    {
        return max(1, (int)ceil($count / self::ROWS_PER_PAGE));
    }

    /**
     * Buttons of a page of the dialog: the sources of the page (the add button of an empty list) and the hints of the keys
     * below
     *
     * @param int $page
     * @param object $plugin_cookies
     * @return array
     */
    protected function get_defs($page, $plugin_cookies)
    {
        $rows = $this->get_rows();
        $pages = self::get_pages_count(count($rows));
        $page = max(0, min($page, $pages - 1));

        $defs = array();
        Control_Factory::add_vgap($defs, 10);
        if (empty($rows)) {
            // sources are added from the popup menu, an empty list has a button for it
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_ADD . $page,
                self::make_button_caption($this->get_add_caption(), get_image_path('add.png')), null,
                self::DLG_BUTTON_WIDTH, self::DLG_BUTTON_HEIGHT);
        }

        $selected = $this->get_existing_selected_ids();
        foreach (array_slice($rows, $page * self::ROWS_PER_PAGE, self::ROWS_PER_PAGE, true) as $idx => $id) {
            list($text, $icon) = $this->get_row_caption($id, $plugin_cookies);
            Control_Factory::add_smart_label_button($defs, $this, self::CONTROL_ROW . $idx,
                self::make_button_caption($text, $icon, in_array($id, $selected, true)), null,
                self::DLG_BUTTON_WIDTH, self::DLG_BUTTON_HEIGHT);
        }

        if (empty($rows)) {
            return $defs;
        }

        // the last page is padded to the height of a full one: the dialog does not shrink when it is reached
        $missing = 0;
        if ($pages > 1) {
            $missing = self::ROWS_PER_PAGE - min(self::ROWS_PER_PAGE, count($rows) - $page * self::ROWS_PER_PAGE);
        }
        Control_Factory::add_vgap($defs, 20 + $missing * self::DLG_ROW_STEP);

        // the arrows that move a source, then the color keys; the popup menu has the same actions
        $text = '';
        foreach (array(
                     array(null, 'arrow_left_btn.png', 'up'),
                     array(null, 'arrow_right_btn.png', 'down'),
                     array(self::KEY_BLUE_ICON, 'edit.png', null)) as $hint) {
            $text .= $text === '' ? '' : '<gap width="30"/>';
            if ($hint[0] !== null) {
                $text .= "<icon dy=\"-6\">$hint[0]</icon><gap width=\"10\"/>";
            }
            $text .= '<icon width="32" height="32" dy="0">' . get_image_path($hint[1]) . '</icon>';
            if ($hint[2] !== null) {
                $text .= '<gap width="10"/><text size="small">' . TR::t($hint[2]) . '</text>';
            }
        }
        if ($pages > 1) {
            $text .= '<gap width="30"/><icon dy="-6">' . self::KEY_P_PLUS_ICON . '</icon><gap width="6"/>'
                . '<icon dy="-6">' . self::KEY_P_MINUS_ICON . '</icon><gap width="10"/>'
                . '<text size="small">' . ($page + 1) . '/' . $pages . '</text>';
        }
        Control_Factory::add_smart_label($defs, $text);

        return $defs;
    }

    /**
     * Caption of a list button: smart label markup of the text, with the icon before it
     *
     * @param string $text escaped text, smart label markup or a %tr% marker
     * @param string|null $icon
     * @param bool|null $checked a source: the check mark of a selected one, the same gap for another one
     * @return string
     */
    protected static function make_button_caption($text, $icon = null, $checked = null)
    {
        // the items of a smart label are aligned by their top: the icons are moved down to the middle of the text
        $caption = '<gap width="10"/>';
        if ($checked !== null) {
            $caption .= $checked ? '<icon width="32" height="32" dy="8">' . get_image_path('check.png') . '</icon>' : '<gap width="32"/>';
            $caption .= '<gap width="10"/>';
        }
        if (!empty($icon)) {
            $caption .= '<icon width="40" height="40" dy="4">' . $icon . '</icon><gap width="10"/>';
        }

        return $caption . "<text dy=\"0\">$text</text>";
    }

    /**
     * Text of the button of a source: the name and the gray status after it; the priority of a selected source is its
     * position in the list
     *
     * @param string $name
     * @param string $status
     * @return string
     */
    protected static function make_row_text($name, $status = '')
    {
        $text = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        if ($status !== '') {
            // the small text is aligned by its top as well: it is moved down to the baseline of the name
            $text .= '</text><gap width="20"/><text dy="10" size="small" color="' . DEF_LABEL_TEXT_COLOR_GRAY . '">'
                . htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
        }

        return $text;
    }
}
