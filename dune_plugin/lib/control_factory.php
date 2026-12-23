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

require_once 'action_factory.php';

class Control_Factory
{
    const SCR_CONTROLS_WIDTH = 850;
    const DLG_CONTROLS_WIDTH = 850;
    const DLG_MAX_CONTROLS_WIDTH = 1400;
    const DLG_BUTTON_WIDTH = 300;

    /**
     * @param User_Input_Handler $handler
     * @param string $name
     * @param array|null $add_params
     * @return array
     */
    public static function apply_action($handler, $name, $add_params)
    {
        $params = array('action_type' => 'apply');
        if (isset($add_params)) {
            $params = safe_merge_array($params, $add_params);
        }

        return User_Input_Handler_Registry::create_action($handler, $name, null, $params);
    }

    /**
     * @param User_Input_Handler $handler
     * @param string $name
     * @param array|null $add_params
     * @return array
     */
    public static function confirm_action($handler, $name, $add_params)
    {
        $params = array('action_type' => 'confirm');
        if (isset($add_params)) {
            $params = safe_merge_array($params, $add_params);
        }

        return User_Input_Handler_Registry::create_action($handler, $name, null, $params);
    }

    /**
     * @param array &$defs
     * @param int $vgap
     * @return void
     */
    public static function add_vgap(&$defs, $vgap)
    {
        $defs[] = array(
            GuiControlDef::kind => GUI_CONTROL_VGAP,
            GuiControlDef::specific_def => array(GuiVGapDef::vgap => $vgap),
        );
    }

    /**
     * @param array &$defs
     * @param string $title
     * @param string $text
     * @param int|false $vgap_after
     * @return void
     */
    public static function add_label(&$defs, $title, $text, $vgap_after = 4)
    {
        $defs[] = array(
            GuiControlDef::name => '',
            GuiControlDef::title => $title,
            GuiControlDef::kind => GUI_CONTROL_LABEL,
            GuiControlDef::specific_def => array(GuiLabelDef::caption => $text),
        );

        if ($vgap_after !== false) {
            self::add_vgap($defs, $vgap_after);
        }
    }

    /**
     * @param array &$defs
     * @param string $title
     * @param string $text
     * @param int $max_lines
     * @return void
     */
    public static function add_multiline_label(&$defs, $title, $text, $max_lines = 2)
    {
        $defs[] = array(
            GuiControlDef::name => '',
            GuiControlDef::title => $title,
            GuiControlDef::kind => GUI_CONTROL_LABEL,
            GuiControlDef::specific_def => array(GuiLabelDef::caption => $text,),
            GuiControlDef::params => array('smart' => false, 'max_lines' => $max_lines),
        );
    }

    /**
     * @param array &$defs
     * @param string $text
     * @param int|false $vgap_after
     * @return void
     */
    public static function add_smart_label(&$defs, $text, $vgap_after = false)
    {
        $defs[] = array(
            GuiControlDef::name => '',
            GuiControlDef::title => null,
            GuiControlDef::kind => GUI_CONTROL_LABEL,
            GuiControlDef::specific_def => array(GuiLabelDef::caption => $text),
            GuiControlDef::params => array('smart' => true),
        );
        if ($vgap_after !== false) {
            self::add_vgap($defs, $vgap_after);
        }
    }

    /**
     * @param array $defs
     * @param string $name
     * @param string $text
     * @param int $max_string_length
     * @param bool $escape the text is plain text (playlist values), not smart label markup
     * @return void
     */
    public static function format_smart_label(&$defs, $name, $text, $max_string_length = 105, $escape = false)
    {
        $lines = wrap_string_to_array($text, $max_string_length);
        if ($escape) {
            // after the wrap: an entity must not be split between two lines
            foreach ($lines as $key => $line) {
                $lines[$key] = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
            }
        }
        if ($name === null) {
            foreach ($lines as $line) {
                Control_Factory::add_smart_label($defs,
                    sprintf("<text color=%s size=small>%s</text>", DEF_LABEL_TEXT_COLOR_WHITE, $line),
                    -30);
            }
        } else {
            $i = 0;
            foreach ($lines as $line) {
                Control_Factory::add_smart_label($defs,
                    sprintf("<gap width=0/><text color=%s size=small>%s</text><gap width=20/><text color=%s size=small>%s</text>",
                        $i++ ? DEF_LABEL_TEXT_COLOR_BLACK : DEF_LABEL_TEXT_COLOR_GOLD, $name, DEF_LABEL_TEXT_COLOR_WHITE, $line),
                    -30
                );
            }
        }
    }

    /**
     * @param array &$defs
     * @param User_Input_Handler $handler
     * @param string $name
     * @param string $title
     * @param string $caption
     * @param array|null $add_params
     * @param int $width
     * @param bool $caption_centered
     * @return void
     */
    public static function add_button(&$defs, $handler, $name, $title, $caption,
                                      $add_params = null, $width = self::SCR_CONTROLS_WIDTH, $caption_centered = false)
    {
        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => $title,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::params => array('button_caption_centered' => $caption_centered),
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => $caption,
                GuiButtonDef::width => $width,
                GuiButtonDef::push_action => self::apply_action($handler, $name, $add_params)
            ),
        );
    }

    /**
     * List button as in the dialogs of the shell (choose_tv_app of shell_ext): the caption is smart label markup
     * (<text>, <icon>, <gap>) aligned to the left, the button is as high as the line
     *
     * @param array &$defs
     * @param User_Input_Handler $handler
     * @param string $name
     * @param string $caption smart label markup, plain text in it must be escaped
     * @param array|null $add_params
     * @param int $width
     * @param int $height
     * @return void
     */
    public static function add_smart_label_button(&$defs, $handler, $name, $caption, $add_params = null,
                                                  $width = self::DLG_CONTROLS_WIDTH, $height = 44)
    {
        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => null,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::params => array(
                'button_caption_centered' => 'no',
                'button_style' => 'smart_label',
                'button_height' => $height,
            ),
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => $caption,
                GuiButtonDef::width => $width,
                GuiButtonDef::push_action => self::apply_action($handler, $name, $add_params)
            ),
        );
    }

    /**
     * @param array &$defs
     * @param User_Input_Handler $handler
     * @param string $name
     * @param string $title
     * @param string $caption
     * @param string $image
     * @param int $width
     * @param array $add_params
     * @return void
     */
    public static function add_image_button(&$defs, $handler, $name, $title, $caption, $image, $width = self::SCR_CONTROLS_WIDTH, &$add_params = array())
    {
        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => $title,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => '',
                GuiButtonDef::width => $width,
                GuiButtonDef::push_action => self::apply_action($handler, $name, $add_params),
            ),
        );

        self::add_vgap($defs, -65);
        // an icon of the firmware skin is bigger than the button: it gets the size of the plugin icons
        $size = strpos($image, 'gui_skin://') === 0 ? " width=64 height=50" : '';
        self::add_smart_label($defs, "<gap width=15/><icon dy='-2'$size>$image</icon><gap width=20/><text dy='-2'>$caption</text>");

        if (isset($add_params[PARAM_RETURN_INDEX])) {
            $add_params[PARAM_RETURN_INDEX] += 2;
        }
    }

    /**
     * @param array &$defs
     * @param string $caption
     * @param bool $caption_centered
     * @param int $width
     * @return void
     */
    public static function add_close_dialog_button(&$defs, $caption, $caption_centered = false, $width = self::DLG_BUTTON_WIDTH)
    {
        $defs[] = array(
            GuiControlDef::name => 'close',
            GuiControlDef::title => null,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::params => array('button_caption_centered' => $caption_centered),
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => $caption,
                GuiButtonDef::width => $width,
                GuiButtonDef::push_action => Action_Factory::close_dialog(),
            ),
        );
    }

    /**
     * @param array &$defs
     * @param bool $caption_centered
     * @return void
     */
    public static function add_ok_button(&$defs, $caption_centered = false)
    {
        Control_Factory::add_close_dialog_button($defs, TR::t('ok'), $caption_centered);
    }

    /**
     * @param array &$defs
     * @param bool $caption_centered
     * @return void
     */
    public static function add_cancel_button(&$defs, $caption_centered = false)
    {
        Control_Factory::add_close_dialog_button($defs, TR::t('cancel'), $caption_centered);
    }

    /**
     * @param array &$defs
     * @param User_Input_Handler $handler
     * @param string $name
     * @param string $caption
     * @param array|null $add_params
     * @param int $width
     * @return void
     */
    public static function add_close_dialog_and_apply_button(&$defs, $handler, $name, $caption, $add_params = null, $width = self::DLG_BUTTON_WIDTH)
    {
        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => null,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => $caption,
                GuiButtonDef::width => $width,
                GuiButtonDef::push_action => Action_Factory::close_dialog_and_run(self::apply_action($handler, $name, $add_params)),
            ),
        );
    }

    /**
     * @param array &$defs
     * @param string $name
     * @param string $caption
     * @param int $width
     * @param array|null $post_action
     * @return void
     */
    public static function add_custom_close_dialog_and_apply_button(&$defs, $name, $caption, $width = self::DLG_BUTTON_WIDTH, $post_action = null)
    {
        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => null,
            GuiControlDef::kind => GUI_CONTROL_BUTTON,
            GuiControlDef::specific_def => array(
                GuiButtonDef::caption => $caption,
                GuiButtonDef::width => $width,
                GuiButtonDef::push_action => Action_Factory::close_dialog_and_run($post_action),
            ),
        );
    }

    /**
     * @param array &$defs
     * @param User_Input_Handler $handler
     * @param string $name
     * @param string $title
     * @param string $initial_value
     * @param bool $numeric
     * @param bool $password
     * @param bool $has_osk
     * @param bool $always_active
     * @param int $width
     * @param bool $need_confirm
     * @param bool $need_apply
     * @param array|null $add_params
     * @return void
     */
    public static function add_text_field(&$defs,
                                          $handler, $name,
                                          $title, $initial_value, $numeric,
                                          $password, $has_osk, $always_active,
                                          $width = self::SCR_CONTROLS_WIDTH,
                                          $need_confirm = false, $need_apply = false, &$add_params = array())
    {
        $apply_action = null;
        if ($need_apply) {
            $apply_action = self::apply_action($handler, $name, $add_params);
        }

        $confirm_action = null;
        if ($need_confirm) {
            $confirm_action = self::confirm_action($handler, $name, $add_params);
        }

        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => $title,
            GuiControlDef::kind => GUI_CONTROL_TEXT_FIELD,
            GuiControlDef::specific_def => array(
                GuiTextFieldDef::initial_value => (string)$initial_value,
                GuiTextFieldDef::numeric => (bool)$numeric,
                GuiTextFieldDef::password => (bool)$password,
                GuiTextFieldDef::has_osk => (bool)$has_osk,
                GuiTextFieldDef::always_active => (bool)$always_active,
                GuiTextFieldDef::width => (int)$width,
                GuiTextFieldDef::apply_action => $apply_action,
                GuiTextFieldDef::confirm_action => $confirm_action,
            ),
        );

        if (isset($add_params[PARAM_RETURN_INDEX])) {
            $add_params[PARAM_RETURN_INDEX] += 1;
        }
    }

    /**
     * @param array &$defs
     * @param User_Input_Handler $handler
     * @param string $name
     * @param string $title
     * @param string $initial_value
     * @param array $value_caption_pairs
     * @param int $width
     * @param array|null $add_params
     * @param bool $need_confirm
     * @param bool $need_apply
     * @return void
     */
    public static function add_combobox(&$defs, $handler, $name, $title, $initial_value, $value_caption_pairs,
                                        $width = Control_Factory::SCR_CONTROLS_WIDTH, &$add_params = array(),
                                        $need_confirm = false, $need_apply = false)
    {
        $apply_action = null;
        if ($need_apply) {
            $apply_action = self::apply_action($handler, $name, $add_params);
        }

        $confirm_action = null;
        if ($need_confirm) {
            $confirm_action = self::confirm_action($handler, $name, $add_params);
        }

        $defs[] = array(
            GuiControlDef::name => $name,
            GuiControlDef::title => $title,
            GuiControlDef::kind => GUI_CONTROL_COMBOBOX,
            GuiControlDef::specific_def => array(
                GuiComboboxDef::initial_value => $initial_value,
                GuiComboboxDef::value_caption_pairs => $value_caption_pairs,
                GuiComboboxDef::width => $width,
                GuiComboboxDef::apply_action => $apply_action,
                GuiComboboxDef::confirm_action => $confirm_action,
            ),
        );

        self::add_vgap($defs, 4);

        if (isset($add_params[PARAM_RETURN_INDEX])) {
            $add_params[PARAM_RETURN_INDEX] += 1;
        }
    }

    /**
     * @return array
     */
    public static function menu_separator()
    {
        return array(GuiMenuItemDef::is_separator => true);
    }

    /**
     * Popup menu of a rows (NewUI) view: the other actions first, a separator, then the items of the colour keys shown in
     * the key hints, given by the caller in the key order (red, green, yellow, blue) with the icons of the keys.
     * The separators at the ends of the other actions and repeated ones are dropped
     *
     * @param array $other_items
     * @param array $key_items
     * @return array
     */
    public static function compose_popup_menu($other_items, $key_items)
    {
        $menu_items = array();
        foreach ($other_items as $item) {
            if (isset($item[GuiMenuItemDef::is_separator])) {
                $last = end($menu_items);
                if ($last === false || isset($last[GuiMenuItemDef::is_separator])) {
                    continue;
                }
            }
            $menu_items[] = $item;
        }

        $last = end($menu_items);
        if ($last !== false && isset($last[GuiMenuItemDef::is_separator])) {
            array_pop($menu_items);
        }

        if (!empty($menu_items) && !empty($key_items)) {
            $menu_items[] = Control_Factory::menu_separator();
        }

        return array_merge($menu_items, $key_items);
    }

    /**
     * @param string|array $img
     * @param int $img_x
     * @param int $img_y
     * @param string $img_halign
     * @param string $img_valign
     * @param bool $above_selection
     * @return false|string
     */
    public static function create_sticker($img, $img_x = 0, $img_y = 0, $img_halign = 'right', $img_valign = 'top', $above_selection = false)
    {
        $items = array();
        if (is_array($img)) {
            // each geometry parameter is an array per image or one value for all images
            // (isset() on a string offset would take one character of 'right')
            foreach ($img as $k => $im) {
                $im_x = is_array($img_x) ? safe_get_value($img_x, $k, 0) : $img_x;
                $im_y = is_array($img_y) ? safe_get_value($img_y, $k, 0) : $img_y;
                $im_halign = is_array($img_halign) ? safe_get_value($img_halign, $k, 'right') : $img_halign;
                $im_valign = is_array($img_valign) ? safe_get_value($img_valign, $k, 'top') : $img_valign;
                $items[] = self::sticker_geometry($im, $im_x, $im_y, $im_halign, $im_valign);
            }
        } else {
            $items[] = self::sticker_geometry($img, $img_x, $img_y, $img_halign, $img_valign);
        }

        return json_encode(array('items' => $items, 'above_selection' => $above_selection));
    }

    /**
     * @param string $img
     * @param int $img_x
     * @param int $img_y
     * @param string $img_halign
     * @param string $img_valign
     * @return array
     */
    public static function sticker_geometry($img, $img_x, $img_y, $img_halign, $img_valign)
    {
        return array(
            'geom' => array('x' => $img_x, 'y' => $img_y, 'halign' => $img_halign, 'valign' => $img_valign),
            'comp' => array('items' => array(array('type' => 'icon', 'url' => $img)))
        );
    }
}
